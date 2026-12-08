<?php
namespace NativePlaywright;

/** CDP over a WebSocket (connectOverCDP). Plain PHP streams; ws:// and wss://. */
final class WebSocketConnection implements CdpConnection
{
    private const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION;

    /** @var resource|null */
    private $sock = null;
    private string $buf = '';
    private string $fragments = '';
    private int $nextId = 1;
    private bool $closed = false;
    private bool $eof = false;

    /** @param array<string,string> $headers extra handshake headers */
    public function __construct(string $url, array $headers = [], float $timeout = 30.0)
    {
        $u = parse_url($url);
        if (!is_array($u) || !isset($u['host']) || !in_array($u['scheme'] ?? '', ['ws', 'wss'], true)) {
            throw new Exception("Invalid WebSocket URL: $url");
        }
        $tls = $u['scheme'] === 'wss';
        $host = (string)$u['host'];
        $port = (int)($u['port'] ?? ($tls ? 443 : 80));
        $path = ($u['path'] ?? '/') . (isset($u['query']) ? '?' . $u['query'] : '');
        $ctx = stream_context_create(['ssl' => ['peer_name' => $host, 'SNI_enabled' => true]]);
        $sock = @stream_socket_client(($tls ? 'ssl' : 'tcp') . "://$host:$port", $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx);
        if ($sock === false) {
            throw new Exception("Cannot connect to $url: $errstr");
        }
        $key = base64_encode(random_bytes(16));
        $req = "GET $path HTTP/1.1\r\nHost: $host:$port\r\nUpgrade: websocket\r\nConnection: Upgrade\r\n"
            . "Sec-WebSocket-Key: $key\r\nSec-WebSocket-Version: 13\r\n";
        foreach ($headers as $k => $v) {
            $req .= "$k: $v\r\n";
        }
        fwrite($sock, $req . "\r\n");
        stream_set_timeout($sock, (int)ceil($timeout));
        $resp = '';
        while (!str_contains($resp, "\r\n\r\n")) {
            $chunk = fread($sock, 8192);
            if ($chunk === false || $chunk === '') {
                throw new Exception("WebSocket handshake with $url failed");
            }
            $resp .= $chunk;
        }
        [$head, $rest] = explode("\r\n\r\n", $resp, 2);
        if (!preg_match('#^HTTP/1\.1 101#', $head)) {
            throw new Exception('WebSocket handshake failed: ' . strtok($head, "\r\n"));
        }
        $this->buf = $rest;
        stream_set_blocking($sock, false);
        $this->sock = $sock;
    }

    private function writeFrame(int $opcode, string $payload): bool
    {
        if ($this->sock === null) {
            return false;
        }
        $len = strlen($payload);
        $frame = chr(0x80 | $opcode);
        if ($len < 126) {
            $frame .= chr(0x80 | $len);
        } elseif ($len < 65536) {
            $frame .= chr(0x80 | 126) . pack('n', $len);
        } else {
            $frame .= chr(0x80 | 127) . pack('J', $len);
        }
        $mask = random_bytes(4);
        $masked = $payload ^ str_repeat($mask, intdiv($len, 4) + 1);
        $data = $frame . $mask . substr($masked, 0, $len);
        while ($data !== '') {
            $n = @fwrite($this->sock, $data);
            if ($n === false) {
                return false;
            }
            if ($n === 0) {
                $r = null;
                $w = [$this->sock];
                $e = null;
                if (@stream_select($r, $w, $e, 1) === false) {
                    return false;
                }
                continue;
            }
            $data = substr($data, $n);
        }
        return true;
    }

    public function send(string $method, array $params = [], string $sessionId = ''): int
    {
        if ($this->closed) {
            throw new Exception("$method: Target page, context or browser has been closed");
        }
        $id = $this->nextId++;
        $json = '{"id":' . $id
            . ',"method":' . json_encode($method)
            . ',"params":' . ($params === [] ? '{}' : json_encode($params, self::JSON_FLAGS))
            . ($sessionId === '' ? '' : ',"sessionId":' . json_encode($sessionId))
            . '}';
        if (!$this->writeFrame(1, $json)) {
            throw new Exception("$method: Target page, context or browser has been closed");
        }
        return $id;
    }

    /** @return list<string> complete text messages in the buffer */
    private function parse(): array
    {
        $out = [];
        while (strlen($this->buf) >= 2) {
            $b0 = ord($this->buf[0]);
            $b1 = ord($this->buf[1]);
            $len = $b1 & 0x7f;
            $off = 2;
            if ($len === 126) {
                if (strlen($this->buf) < 4) {
                    break;
                }
                $len = unpack('n', substr($this->buf, 2, 2))[1];
                $off = 4;
            } elseif ($len === 127) {
                if (strlen($this->buf) < 10) {
                    break;
                }
                $len = unpack('J', substr($this->buf, 2, 8))[1];
                $off = 10;
            }
            $maskLen = ($b1 & 0x80) ? 4 : 0;
            if (strlen($this->buf) < $off + $maskLen + $len) {
                break;
            }
            $payload = substr($this->buf, $off + $maskLen, $len);
            if ($maskLen) {
                $payload ^= str_repeat(substr($this->buf, $off, 4), intdiv($len, 4) + 1);
                $payload = substr($payload, 0, $len);
            }
            $this->buf = (string)substr($this->buf, $off + $maskLen + $len);
            $opcode = $b0 & 0x0f;
            $fin = ($b0 & 0x80) !== 0;
            if ($opcode === 8) {
                $this->eof = true;
                break;
            }
            if ($opcode === 9) {
                $this->writeFrame(10, $payload);
                continue;
            }
            if ($opcode === 10) {
                continue;
            }
            $this->fragments .= $payload;
            if ($fin) {
                $out[] = $this->fragments;
                $this->fragments = '';
            }
        }
        return $out;
    }

    public function read(float $timeout = 0.0): ?array
    {
        if ($this->closed || $this->sock === null) {
            return null;
        }
        $texts = $this->parse();
        if ($texts === [] && !$this->eof && $timeout > 0) {
            $r = [$this->sock];
            $w = $e = null;
            $sec = (int)floor($timeout);
            @stream_select($r, $w, $e, $sec, (int)(($timeout - $sec) * 1e6));
        }
        while (!$this->eof) {
            $chunk = @fread($this->sock, 1048576);
            if ($chunk === false || ($chunk === '' && feof($this->sock))) {
                $this->eof = true;
                break;
            }
            if ($chunk === '') {
                break;
            }
            $this->buf .= $chunk;
        }
        $texts = array_merge($texts, $this->parse());
        if ($texts === [] && $this->eof) {
            return null;
        }
        $out = [];
        foreach ($texts as $t) {
            $m = json_decode($t, true, 512);
            if (is_array($m)) {
                $out[] = $m;
            }
        }
        return $out;
    }

    public function fd(): mixed
    {
        return $this->sock;
    }

    public function pid(): int
    {
        return 0;
    }

    public function shutdown(): void
    {
        $this->writeFrame(8, pack('n', 1000));
    }

    public function isClosed(): bool
    {
        return $this->closed;
    }

    public function close(bool $graceful = true): void
    {
        if ($this->closed) {
            return;
        }
        $this->closed = true;
        if ($graceful) {
            $this->writeFrame(8, pack('n', 1000));
        }
        if ($this->sock !== null) {
            @fclose($this->sock);
            $this->sock = null;
        }
    }
}

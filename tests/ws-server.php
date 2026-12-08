<?php
// Minimal WebSocket echo server for the e2e tests: replies "echo:<message>" to text frames.
//   php tests/ws-server.php 127.0.0.1:8003
$server = stream_socket_server('tcp://' . ($argv[1] ?? '127.0.0.1:8003'), $errno, $errstr);
if (!$server) {
    fwrite(STDERR, "$errstr\n");
    exit(1);
}
$clients = [];
$buffers = [];
function frame(string $payload, int $opcode = 1): string
{
    $len = strlen($payload);
    $head = chr(0x80 | $opcode);
    if ($len < 126) {
        $head .= chr($len);
    } elseif ($len < 65536) {
        $head .= chr(126) . pack('n', $len);
    } else {
        $head .= chr(127) . pack('J', $len);
    }
    return $head . $payload;
}
while (true) {
    $read = array_merge([$server], $clients);
    $w = $e = null;
    if (stream_select($read, $w, $e, null) === false) {
        break;
    }
    foreach ($read as $s) {
        if ($s === $server) {
            $c = stream_socket_accept($server);
            if ($c) {
                $clients[(int)$c] = $c;
                $buffers[(int)$c] = ['hs' => false, 'buf' => ''];
            }
            continue;
        }
        $id = (int)$s;
        $data = fread($s, 65536);
        if ($data === '' || $data === false) {
            fclose($s);
            unset($clients[$id], $buffers[$id]);
            continue;
        }
        $buffers[$id]['buf'] .= $data;
        if (!$buffers[$id]['hs']) {
            $pos = strpos($buffers[$id]['buf'], "\r\n\r\n");
            if ($pos === false) {
                continue;
            }
            preg_match('/Sec-WebSocket-Key: (.+)\r\n/i', $buffers[$id]['buf'], $m);
            $accept = base64_encode(sha1(trim($m[1] ?? '') . '258EAFA5-E914-47DA-95CA-C5AB0DC85B11', true));
            fwrite($s, "HTTP/1.1 101 Switching Protocols\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Accept: $accept\r\n\r\n");
            $buffers[$id]['hs'] = true;
            $buffers[$id]['buf'] = substr($buffers[$id]['buf'], $pos + 4);
        }
        $buf = &$buffers[$id]['buf'];
        while (strlen($buf) >= 2) {
            $op = ord($buf[0]) & 0x0f;
            $len = ord($buf[1]) & 0x7f;
            $off = 2;
            if ($len === 126) {
                if (strlen($buf) < 4) break;
                $len = unpack('n', substr($buf, 2, 2))[1];
                $off = 4;
            } elseif ($len === 127) {
                if (strlen($buf) < 10) break;
                $len = unpack('J', substr($buf, 2, 8))[1];
                $off = 10;
            }
            if (strlen($buf) < $off + 4 + $len) break;
            $mask = substr($buf, $off, 4);
            $payload = substr($buf, $off + 4, $len);
            $buf = substr($buf, $off + 4 + $len);
            $plain = '';
            for ($i = 0; $i < $len; $i++) {
                $plain .= $payload[$i] ^ $mask[$i % 4];
            }
            if ($op === 8) {
                fwrite($s, frame(substr($plain, 0, 2) ?: pack('n', 1000), 8));
                fclose($s);
                unset($clients[$id], $buffers[$id]);
                break;
            }
            if ($op === 9) {
                fwrite($s, frame($plain, 10));
            } elseif ($op === 1 || $op === 2) {
                fwrite($s, frame($op === 1 ? 'echo:' . $plain : $plain, $op));
            }
        }
        unset($buf);
    }
}

<?php
namespace NativePlaywright;

use NativePlaywright\Native\Pipe;

/** One Chrome process + its CDP pipe. Raw frames come from the native Pipe class (ext/pipe.c). */
final class Connection implements CdpConnection
{
    private const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION;

    private Pipe $pipe;
    private int $nextId = 1;
    private bool $closed = false;

    /** @param array<string,string>|null $env full environment for the browser (null = inherit) */
    public function __construct(string $executable, array $args = [], string $userDataDir = '', ?array $env = null)
    {
        $this->pipe = Pipe::spawn($executable, $args, $userDataDir, $env);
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
        if (!$this->pipe->write($json)) {
            throw new Exception("$method: Target page, context or browser has been closed");
        }
        return $id;
    }

    /**
     * Decoded messages available now, waiting up to $timeout seconds.
     * Returns null when the browser closed the pipe.
     */
    public function read(float $timeout = 0.0): ?array
    {
        if ($this->closed) {
            return null;
        }
        $frames = $this->pipe->read($timeout);
        if ($frames === null) {
            return null;
        }
        $out = [];
        foreach ($frames as $f) {
            $m = json_decode($f, true, 512);
            if (is_array($m)) {
                $out[] = $m;
            }
        }
        return $out;
    }

    public function shutdown(): void
    {
        try {
            $this->send('Browser.close');
        } catch (Exception $e) {
        }
    }

    public function fd(): mixed
    {
        return $this->pipe->fd();
    }

    public function pid(): int
    {
        return $this->pipe->pid();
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
        $this->pipe->close($graceful);
    }
}

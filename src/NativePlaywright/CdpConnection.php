<?php
namespace NativePlaywright;

/** A CDP message channel: the browser pipe (Connection) or a WebSocket (WebSocketConnection, connectOverCDP). */
interface CdpConnection
{
    public function send(string $method, array $params = [], string $sessionId = ''): int;

    /** Decoded messages available now (waiting up to $timeout seconds); null once the channel is closed. */
    public function read(float $timeout = 0.0): ?array;

    /** Something Swoole\Coroutine\System::waitEvent() accepts (fd int or stream). */
    public function fd(): mixed;

    /** Browser process id, 0 when not launched by us. */
    public function pid(): int;

    /** Ask the other side to finish: Browser.close for a launched browser, a WebSocket close frame otherwise. */
    public function shutdown(): void;

    public function isClosed(): bool;

    public function close(bool $graceful = true): void;
}

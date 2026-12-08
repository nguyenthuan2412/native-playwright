<?php
namespace NativePlaywright;

/**
 * A WebSocket opened by the page (observation only; see routeWebSocket() to intercept).
 * Events: framesent (array{payload:string, binary:bool}), framereceived (same), socketerror (string), close
 */
final class WebSocket
{
    use EventEmitter;

    private bool $closed = false;

    public function __construct(private Page $page, private string $url)
    {
    }

    protected function transport(): Transport
    {
        return $this->page->transportForEvents();
    }

    protected function defaultTimeout(): float
    {
        return $this->page->timeoutSeconds([]);
    }

    public function url(): string
    {
        return $this->url;
    }

    public function isClosed(): bool
    {
        return $this->closed;
    }

    /** @internal */
    public function onFrame(string $event, array $response): void
    {
        $binary = (int)($response['opcode'] ?? 1) === 2;
        $payload = (string)($response['payloadData'] ?? '');
        $this->emit($event, ['payload' => $binary ? (string)base64_decode($payload) : $payload, 'binary' => $binary]);
    }

    /** @internal */
    public function onError(string $message): void
    {
        $this->emit('socketerror', $message);
    }

    /** @internal */
    public function onClose(): void
    {
        if ($this->closed) {
            return;
        }
        $this->closed = true;
        $this->emit('close', $this);
    }
}

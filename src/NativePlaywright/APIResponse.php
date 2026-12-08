<?php
namespace NativePlaywright;

/** Response of an APIRequestContext call. */
final class APIResponse
{
    private bool $disposed = false;

    /** @param list<array{name:string,value:string}> $headers */
    public function __construct(
        private string $url,
        private int $status,
        private string $statusText,
        private array $headers,
        private ?string $body,
    ) {
    }

    public function url(): string
    {
        return $this->url;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function statusText(): string
    {
        return $this->statusText;
    }

    public function ok(): bool
    {
        return $this->status >= 200 && $this->status <= 299;
    }

    /** Lower-cased names; repeated headers joined with ", " (set-cookie with "\n"). */
    public function headers(): array
    {
        $out = [];
        foreach ($this->headers as $h) {
            $k = strtolower($h['name']);
            $sep = $k === 'set-cookie' ? "\n" : ', ';
            $out[$k] = isset($out[$k]) ? $out[$k] . $sep . $h['value'] : $h['value'];
        }
        return $out;
    }

    /** @return list<array{name:string,value:string}> */
    public function headersArray(): array
    {
        return $this->headers;
    }

    public function body(): string
    {
        if ($this->disposed || $this->body === null) {
            throw new Exception('Response has been disposed');
        }
        return $this->body;
    }

    public function text(): string
    {
        return $this->body();
    }

    public function json(): mixed
    {
        return json_decode($this->body(), true, 512, JSON_THROW_ON_ERROR);
    }

    /** Free the body. */
    public function dispose(): void
    {
        $this->disposed = true;
        $this->body = null;
    }
}

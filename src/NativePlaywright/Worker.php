<?php
namespace NativePlaywright;

/** A dedicated web worker or a service worker (Playwright Worker). Events: close */
final class Worker
{
    use EventEmitter;

    private int $contextId = 0;
    private bool $closed = false;
    private int $listenerId = 0;

    public function __construct(private Transport $t, public readonly string $sessionId, private string $url, private float $timeout)
    {
        $self = $this;
        $this->listenerId = $t->on($sessionId, static function (string $method, array $params) use ($self): void {
            $self->onProtocolEvent($method, $params);
        });
    }

    /** @internal called while the worker is paused on start */
    public function initialize(): void
    {
        $this->t->callMany([['Runtime.enable'], ['Runtime.runIfWaitingForDebugger']], $this->sessionId, true);
        // the worker thread handles this after its top-level script task: once it returns, the script has run
        try {
            $this->t->call('Runtime.evaluate', ['expression' => '0'], $this->sessionId, $this->timeout);
        } catch (Exception $e) {
        }
    }

    /** @internal */
    public function onProtocolEvent(string $method, array $p): void
    {
        if ($method === 'Runtime.executionContextCreated') {
            $this->contextId = (int)$p['context']['id'];
        } elseif ($method === 'Runtime.executionContextsCleared') {
            $this->contextId = 0;
        }
    }

    protected function transport(): Transport
    {
        return $this->t;
    }

    protected function defaultTimeout(): float
    {
        return $this->timeout;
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
    public function send(string $method, array $params = []): array
    {
        if ($this->closed) {
            throw new Exception("$method: Worker has been closed");
        }
        return $this->t->call($method, $params, $this->sessionId, $this->timeout);
    }

    /** @internal */
    public function releaseObject(string $objectId): void
    {
        try {
            $this->send('Runtime.releaseObject', ['objectId' => $objectId]);
        } catch (Exception $e) {
        }
    }

    /** @internal */
    public function wrapHandle(array $remote, mixed $owner = null): JSHandle
    {
        return new JSHandle($this, $remote);
    }

    private function context(): int
    {
        $deadline = microtime(true) + $this->timeout;
        while ($this->contextId === 0) {
            if ($this->closed) {
                throw new Exception('Worker has been closed');
            }
            if (microtime(true) > $deadline) {
                throw new TimeoutError('worker.evaluate: worker did not start');
            }
            $this->t->sleep(0.01);
        }
        return $this->contextId;
    }

    /** @internal */
    public function callUserFunction(string $js, mixed $arg, array $lead, string $objectId, int $contextId, bool $returnHandle, mixed $owner = null): mixed
    {
        $p = Util::userFunctionCall($js, $arg, $lead, $returnHandle);
        if ($objectId !== '') {
            $p['objectId'] = $objectId;
        } else {
            $p['executionContextId'] = $contextId !== 0 ? $contextId : $this->context();
        }
        $r = $this->send('Runtime.callFunctionOn', $p);
        if (isset($r['exceptionDetails'])) {
            $d = (array)$r['exceptionDetails'];
            throw new Exception('worker.evaluate: ' . (string)($d['exception']['description'] ?? $d['text'] ?? 'error'));
        }
        return $returnHandle ? $this->wrapHandle((array)$r['result']) : Util::remoteValue((array)$r['result']);
    }

    /** Expression or function source, evaluated in the worker. */
    public function evaluate(string $js, mixed $arg = null): mixed
    {
        return $this->callUserFunction($js, $arg, [], '', 0, false);
    }

    public function evaluateHandle(string $js, mixed $arg = null): JSHandle
    {
        return $this->callUserFunction($js, $arg, [], '', 0, true);
    }

    /** @internal */
    public function didClose(): void
    {
        if ($this->closed) {
            return;
        }
        $this->closed = true;
        $this->t->off($this->sessionId, $this->listenerId);
        $this->emit('close', $this);
    }
}

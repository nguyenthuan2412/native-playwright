<?php
namespace NativePlaywright;

/** A reference to a JavaScript value in the page (Playwright JSHandle). */
class JSHandle
{
    protected bool $disposed = false;

    /** @param array $remote CDP RemoteObject */
    public function __construct(protected Frame|Worker $frame, protected array $remote)
    {
    }

    /** Page (for frames) or Worker that owns the JavaScript realm of this value. */
    private function scope(): Page|Worker
    {
        return $this->frame instanceof Frame ? $this->frame->page() : $this->frame;
    }

    /** @internal */
    public function objectId(): string
    {
        return (string)($this->remote['objectId'] ?? '');
    }

    /** @internal Runtime.callFunctionOn argument for this value */
    public function asCallArgument(): array
    {
        if ($this->objectId() !== '') {
            return ['objectId' => $this->objectId()];
        }
        if (isset($this->remote['unserializableValue'])) {
            return ['unserializableValue' => $this->remote['unserializableValue']];
        }
        return ['value' => $this->remote['value'] ?? null];
    }

    /** @internal */
    public function frame(): Frame|Worker
    {
        return $this->frame;
    }

    /** Run $js with this value as its first argument. */
    public function evaluate(string $js, mixed $arg = null): mixed
    {
        return $this->scope()->callUserFunction($js, $arg, [$this], $this->objectId(), 0, false, $this->frame);
    }

    public function evaluateHandle(string $js, mixed $arg = null): JSHandle
    {
        return $this->scope()->callUserFunction($js, $arg, [$this], $this->objectId(), 0, true, $this->frame);
    }

    public function getProperty(string $name): JSHandle
    {
        if ($this->objectId() === '') {
            return new JSHandle($this->frame, ['type' => 'undefined']);
        }
        return $this->scope()->callUserFunction('(o, n) => o[n]', $name, [$this], $this->objectId(), 0, true, $this->frame);
    }

    /** @return array<string, JSHandle> own enumerable properties */
    public function getProperties(): array
    {
        if ($this->objectId() === '') {
            return [];
        }
        $page = $this->scope();
        $r = $page->send('Runtime.getProperties', ['objectId' => $this->objectId(), 'ownProperties' => true]);
        $out = [];
        foreach ((array)($r['result'] ?? []) as $p) {
            if (empty($p['enumerable']) || !isset($p['value'])) {
                continue;
            }
            $out[(string)$p['name']] = $page->wrapHandle((array)$p['value'], $this->frame);
        }
        return $out;
    }

    /** JSON-serializable copy of the value. */
    public function jsonValue(): mixed
    {
        if ($this->objectId() === '') {
            return Util::remoteValue($this->remote);
        }
        return $this->scope()->callUserFunction('(o) => o', null, [$this], $this->objectId(), 0, false, $this->frame);
    }

    public function asElement(): ?ElementHandle
    {
        return null;
    }

    public function dispose(): void
    {
        if ($this->disposed || $this->objectId() === '') {
            return;
        }
        $this->disposed = true;
        $this->scope()->releaseObject($this->objectId());
    }

    public function __toString(): string
    {
        $type = (string)($this->remote['subtype'] ?? $this->remote['type'] ?? 'object');
        if ($this->objectId() === '') {
            return 'JSHandle@' . Expect::show(Util::remoteValue($this->remote));
        }
        return 'JSHandle@' . $type;
    }
}

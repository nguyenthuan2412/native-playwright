<?php
namespace NativePlaywright;

/**
 * A reference to a DOM element (Playwright ElementHandle). Prefer Locator in new code: a handle points at one
 * element instance and goes stale when the page re-renders it.
 * Actions reuse the Locator machinery (auto-waiting, actionability) through an internal selector.
 */
final class ElementHandle extends JSHandle
{
    private int $registeredId = 0;
    private int $registeredContext = 0;

    public function asElement(): ?ElementHandle
    {
        return $this;
    }

    /** @internal a Locator that resolves to exactly this element */
    public function locator(): Locator
    {
        $ctx = $this->frame->ensureUtilContext();
        if ($this->registeredId === 0 || $this->registeredContext !== $ctx) {
            $util = $this->frame->adoptToUtil($this->objectId());
            $this->registeredId = (int)$this->frame->page()->callFunction('function () { return __pwlite.register(this); }', [], $util);
            $this->frame->page()->releaseObject($util);
            $this->registeredContext = $ctx;
        }
        return new Locator($this->frame, 'internal:handle=' . $this->registeredId);
    }

    private function scoped(string $selector): Locator
    {
        return new Locator($this->frame, $this->locator()->selector() . ' >> ' . $selector);
    }

    // ------------------------------------------------------------ queries inside the element

    public function querySelector(string $selector): ?ElementHandle
    {
        return $this->scoped($selector)->first()->elementHandleNow();
    }

    /** @return list<ElementHandle> */
    public function querySelectorAll(string $selector): array
    {
        return $this->scoped($selector)->elementHandles();
    }

    public function evalOnSelector(string $selector, string $js, mixed $arg = null): mixed
    {
        return $this->scoped($selector)->first()->evaluate($js, $arg, ['timeout' => 0]);
    }

    public function evalOnSelectorAll(string $selector, string $js, mixed $arg = null): mixed
    {
        return $this->scoped($selector)->evaluateAll($js, $arg);
    }

    /** options: state (attached|detached|visible|hidden), timeout */
    public function waitForSelector(string $selector, array $options = []): ?ElementHandle
    {
        $l = $this->scoped($selector);
        $l->waitFor($options);
        $state = (string)($options['state'] ?? 'visible');
        return ($state === 'detached' || $state === 'hidden') ? null : $l->first()->elementHandle($options);
    }

    /** state: visible | hidden | stable | enabled | disabled | editable. options: timeout */
    public function waitForElementState(string $state, array $options = []): void
    {
        $l = $this->locator();
        $page = $this->frame->page();
        $timeout = $page->timeoutSeconds($options);
        $deadline = microtime(true) + $timeout;
        while (true) {
            $ok = match ($state) {
                'visible' => $l->isVisible(),
                'hidden' => $l->isHidden(),
                'enabled' => $l->isEnabled(['timeout' => 0]),
                'disabled' => $l->isDisabled(['timeout' => 0]),
                'editable' => $l->isEditable(['timeout' => 0]),
                'stable' => $this->isStable(),
                default => throw new Exception("Unknown element state: $state"),
            };
            if ($ok) {
                return;
            }
            if ($timeout > 0 && microtime(true) >= $deadline) {
                throw new TimeoutError(sprintf('elementHandle.waitForElementState: Timeout %dms exceeded waiting for "%s".', (int)($timeout * 1000), $state));
            }
            $page->waitForTimeout(50);
        }
    }

    private function isStable(): bool
    {
        return (bool)$this->evaluate('async (e) => { const r1 = e.getBoundingClientRect(); await new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r)));'
            . ' const r2 = e.getBoundingClientRect(); return r1.x === r2.x && r1.y === r2.y && r1.width === r2.width && r1.height === r2.height; }');
    }

    /** The frame this element belongs to. */
    public function ownerFrame(): Frame
    {
        return $this->frame;
    }

    /** For <iframe>/<frame> elements: the frame inside, otherwise null. */
    public function contentFrame(): ?Frame
    {
        $node = (array)($this->frame->page()->send('DOM.describeNode', ['objectId' => $this->objectId()])['node'] ?? []);
        $fid = (string)($node['frameId'] ?? '');
        return $fid === '' ? null : $this->frame->page()->frameById($fid);
    }

    // ------------------------------------------------------------ actions & reads (same options as Locator)

    public function click(array $options = []): void { $this->locator()->click($options); }
    public function dblclick(array $options = []): void { $this->locator()->dblclick($options); }
    public function tap(array $options = []): void { $this->locator()->tap($options); }
    public function hover(array $options = []): void { $this->locator()->hover($options); }
    public function fill(string $value, array $options = []): void { $this->locator()->fill($value, $options); }
    public function type(string $text, array $options = []): void { $this->locator()->pressSequentially($text, $options); }
    public function press(string $key, array $options = []): void { $this->locator()->press($key, $options); }
    public function focus(): void { $this->locator()->focus(); }
    public function check(array $options = []): void { $this->locator()->check($options); }
    public function uncheck(array $options = []): void { $this->locator()->uncheck($options); }
    public function setChecked(bool $checked, array $options = []): void { $this->locator()->setChecked($checked, $options); }
    public function selectOption(string|array $values, array $options = []): array { return $this->locator()->selectOption($values, $options); }
    public function selectText(array $options = []): void { $this->locator()->selectText($options); }
    public function setInputFiles(string|array $files, array $options = []): void { $this->locator()->setInputFiles($files, $options); }
    public function dispatchEvent(string $type, array $eventInit = []): void { $this->locator()->dispatchEvent($type, $eventInit); }
    public function scrollIntoViewIfNeeded(array $options = []): void { $this->locator()->scrollIntoViewIfNeeded($options); }
    public function screenshot(array $options = []): string { return $this->locator()->screenshot($options); }
    public function boundingBox(): ?array { return $this->locator()->boundingBox(['timeout' => 0]); }
    public function textContent(): ?string { return $this->locator()->textContent(); }
    public function innerText(): string { return $this->locator()->innerText(); }
    public function innerHTML(): string { return $this->locator()->innerHTML(); }
    public function getAttribute(string $name): ?string { return $this->locator()->getAttribute($name); }
    public function inputValue(array $options = []): string { return $this->locator()->inputValue($options); }
    public function isVisible(): bool { return $this->locator()->isVisible(); }
    public function isHidden(): bool { return $this->locator()->isHidden(); }
    public function isEnabled(): bool { return $this->locator()->isEnabled(); }
    public function isDisabled(): bool { return $this->locator()->isDisabled(); }
    public function isEditable(): bool { return $this->locator()->isEditable(); }
    public function isChecked(): bool { return $this->locator()->isChecked(); }

    public function __toString(): string
    {
        return 'JSHandle@node';
    }
}

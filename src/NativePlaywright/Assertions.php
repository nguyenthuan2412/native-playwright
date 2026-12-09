<?php
namespace NativePlaywright;

/** Shared machinery for expect() assertion objects: negation, soft mode, retrying, messages. */
abstract class Assertions
{
    private const INTERVALS = [100, 250, 500, 1000];

    public function __construct(
        protected mixed $actual,
        protected string $message,
        protected bool $soft,
        protected bool $isNot,
    ) {
    }

    /** Negate the next matcher: expect($x)->not()->toBeVisible() */
    public function not(): static
    {
        $c = clone $this;
        $c->isNot = !$this->isNot;
        return $c;
    }

    abstract protected function subject(): string;

    /** Page whose trace records this assertion (null: not traced). */
    protected function tracePage(): ?Page
    {
        return null;
    }

    /** Called between retries (sleeps through the browser transport when there is one). */
    protected function sleep(float $ms): void
    {
        Util::sleep($ms / 1000);
    }

    /**
     * Retry $probe until it reports pass !== isNot or the timeout expires.
     * $probe returns ['pass' => bool, 'received' => mixed].
     */
    protected function assertRetrying(string $matcher, mixed $expected, array $options, \Closure $probe): void
    {
        $page = $this->tracePage();
        if ($page === null) {
            $this->assertLoop($matcher, $expected, $options, $probe);
            return;
        }
        $page->traced('Frame', 'expect', ['expression' => $matcher, 'isNot' => $this->isNot], 'expect.' . ($this->isNot ? 'not.' : '') . $matcher,
            fn() => $this->assertLoop($matcher, $expected, $options, $probe));
    }

    private function assertLoop(string $matcher, mixed $expected, array $options, \Closure $probe): void
    {
        $timeout = (float)($options['timeout'] ?? Expect::$timeout);
        $deadline = microtime(true) + $timeout / 1000;
        $last = ['pass' => false, 'received' => null];
        $i = 0;
        while (true) {
            $last = $probe();
            if ((bool)($last['pass'] ?? false) !== $this->isNot) {
                return;
            }
            $left = ($deadline - microtime(true)) * 1000;
            if ($left <= 0) {
                break;
            }
            $this->sleep(min(self::INTERVALS[min($i, 3)], $left));
            $i++;
        }
        $this->failWith($matcher, $expected, $last['received'] ?? null, $timeout, !empty($last['missing']));
    }

    protected function assertOnce(string $matcher, mixed $expected, bool $pass, mixed $received): void
    {
        if ($pass === $this->isNot) {
            $this->failWith($matcher, $expected, $received, null, false);
        }
    }

    protected function failWith(string $matcher, mixed $expected, mixed $received, ?float $timeout, bool $missing): void
    {
        $not = $this->isNot ? '.not' : '';
        $msg = ($this->message !== '' ? $this->message . "\n\n" : '')
            . "expect({$this->subject()}){$not}.{$matcher}() failed\n\n"
            . ($expected === null && in_array($matcher, ['toBeVisible', 'toBeHidden', 'toBeEnabled', 'toBeDisabled', 'toBeChecked', 'toBeEditable', 'toBeEmpty', 'toBeFocused', 'toBeAttached', 'toBeInViewport', 'toBeOK'], true)
                ? ''
                : 'Expected: ' . ($this->isNot ? 'not ' : '') . Expect::show($expected) . "\n")
            . 'Received: ' . ($missing ? '<element(s) not found>' : Expect::show($received))
            . ($timeout !== null ? "\nTimeout: " . (int)$timeout . 'ms' : '');
        Expect::report(new ExpectError($msg), $this->soft);
    }
}

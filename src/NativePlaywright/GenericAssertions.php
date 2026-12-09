<?php
namespace NativePlaywright;

/**
 * expect(value) matchers (Jest-style, as in Playwright Test), and Expect::poll(fn).
 * In poll mode every matcher re-runs the closure until it passes or times out.
 */
final class GenericAssertions extends Assertions
{
    private const POLL_INTERVALS = [100, 250, 500, 1000];

    public function __construct(
        mixed $actual,
        string $message,
        bool $soft,
        bool $isNot,
        private array $pollOptions = [],
        private bool $poll = false,
    ) {
        parent::__construct($actual, $message, $soft, $isNot);
    }

    protected function subject(): string
    {
        return $this->poll ? 'poll' : 'value';
    }

    /** @param \Closure(mixed): bool $test */
    private function check(string $matcher, mixed $expected, \Closure $test): void
    {
        if (!$this->poll) {
            $this->assertOnce($matcher, $expected, (bool)$test($this->actual), $this->actual);
            return;
        }
        $fn = $this->actual;
        $timeout = (float)($this->pollOptions['timeout'] ?? Expect::$timeout);
        $intervals = (array)($this->pollOptions['intervals'] ?? self::POLL_INTERVALS);
        $deadline = microtime(true) + $timeout / 1000;
        $i = 0;
        $value = null;
        while (true) {
            $value = $fn();
            if ((bool)$test($value) !== $this->isNot) {
                return;
            }
            $left = ($deadline - microtime(true)) * 1000;
            if ($left <= 0) {
                break;
            }
            Util::sleep(min((float)$intervals[min($i, count($intervals) - 1)], $left) / 1000);
            $i++;
        }
        $this->failWith($matcher, $expected, $value, $timeout, false);
    }

    /** @internal */
    public static function deepEqual(mixed $a, mixed $b, bool $strict): bool
    {
        if (is_array($a) && is_array($b)) {
            if (count($a) !== count($b)) {
                return false;
            }
            if ($strict && array_is_list($a) !== array_is_list($b)) {
                return false;
            }
            foreach ($a as $k => $v) {
                if (!array_key_exists($k, $b) || !self::deepEqual($v, $b[$k], $strict)) {
                    return false;
                }
            }
            return true;
        }
        if (is_object($a) && is_object($b)) {
            if ($strict && get_class($a) !== get_class($b)) {
                return false;
            }
            return self::deepEqual(get_object_vars($a), get_object_vars($b), $strict);
        }
        if (is_float($a) || is_float($b)) {
            if (is_numeric($a) && is_numeric($b)) {
                return (float)$a === (float)$b || (is_nan((float)$a) && is_nan((float)$b));
            }
        }
        return $a === $b;
    }

    private static function subset(mixed $actual, mixed $expected): bool
    {
        if (!is_array($expected)) {
            return self::deepEqual($actual, $expected, false);
        }
        if (is_object($actual)) {
            $actual = get_object_vars($actual);
        }
        if (!is_array($actual)) {
            return false;
        }
        foreach ($expected as $k => $v) {
            if (!array_key_exists($k, $actual) || !self::subset($actual[$k], $v)) {
                return false;
            }
        }
        return true;
    }

    public function toBe(mixed $expected): void
    {
        $this->check('toBe', $expected, static fn($v): bool => $v === $expected || (is_float($v) && is_float($expected) && is_nan($v) && is_nan($expected)));
    }

    /** Recursive equality; associative key order does not matter. */
    public function toEqual(mixed $expected): void
    {
        $this->check('toEqual', $expected, static fn($v): bool => self::deepEqual($v, $expected, false));
    }

    /** Recursive equality that also compares types and list-vs-map shape. */
    public function toStrictEqual(mixed $expected): void
    {
        $this->check('toStrictEqual', $expected, static fn($v): bool => self::deepEqual($v, $expected, true));
    }

    public function toBeTruthy(): void
    {
        $this->check('toBeTruthy', true, static fn($v): bool => (bool)$v);
    }

    public function toBeFalsy(): void
    {
        $this->check('toBeFalsy', false, static fn($v): bool => !$v);
    }

    public function toBeNull(): void
    {
        $this->check('toBeNull', null, static fn($v): bool => $v === null);
    }

    public function toBeDefined(): void
    {
        $this->check('toBeDefined', 'defined', static fn($v): bool => $v !== null);
    }

    public function toBeUndefined(): void
    {
        $this->check('toBeUndefined', null, static fn($v): bool => $v === null);
    }

    public function toBeNaN(): void
    {
        $this->check('toBeNaN', NAN, static fn($v): bool => is_float($v) && is_nan($v));
    }

    public function toBeInstanceOf(string $class): void
    {
        $this->check('toBeInstanceOf', $class, static fn($v): bool => $v instanceof $class);
    }

    public function toBeGreaterThan(int|float $n): void
    {
        $this->check('toBeGreaterThan', $n, static fn($v): bool => is_numeric($v) && $v > $n);
    }

    public function toBeGreaterThanOrEqual(int|float $n): void
    {
        $this->check('toBeGreaterThanOrEqual', $n, static fn($v): bool => is_numeric($v) && $v >= $n);
    }

    public function toBeLessThan(int|float $n): void
    {
        $this->check('toBeLessThan', $n, static fn($v): bool => is_numeric($v) && $v < $n);
    }

    public function toBeLessThanOrEqual(int|float $n): void
    {
        $this->check('toBeLessThanOrEqual', $n, static fn($v): bool => is_numeric($v) && $v <= $n);
    }

    /** |actual - expected| < 10^-digits / 2 */
    public function toBeCloseTo(float $expected, int $digits = 2): void
    {
        $this->check('toBeCloseTo', $expected, static fn($v): bool => is_numeric($v) && abs((float)$v - $expected) < pow(10, -$digits) / 2);
    }

    /** Substring of a string, or element (===) of an array. */
    public function toContain(mixed $item): void
    {
        $this->check('toContain', $item, static fn($v): bool => is_string($v) ? (is_string($item) && str_contains($v, $item)) : (is_array($v) && in_array($item, $v, true)));
    }

    /** Array contains an element equal (toEqual) to $item. */
    public function toContainEqual(mixed $item): void
    {
        $this->check('toContainEqual', $item, static function ($v) use ($item): bool {
            if (!is_array($v)) {
                return false;
            }
            foreach ($v as $x) {
                if (self::deepEqual($x, $item, false)) {
                    return true;
                }
            }
            return false;
        });
    }

    /** count() of an array/Countable, or mb_strlen() of a string. */
    public function toHaveLength(int $length): void
    {
        $this->check('toHaveLength', $length, static fn($v): bool => (is_string($v) ? mb_strlen($v) : (is_countable($v) ? count($v) : -1)) === $length);
    }

    /** "a.b.0.c" path exists (and equals $value when given). */
    public function toHaveProperty(string $path, mixed ...$value): void
    {
        $this->check('toHaveProperty', $value === [] ? $path : [$path => $value[0]], static function ($v) use ($path, $value): bool {
            foreach (explode('.', $path) as $k) {
                if (is_array($v) && array_key_exists($k, $v)) {
                    $v = $v[$k];
                } elseif (is_object($v) && property_exists($v, $k)) {
                    $v = $v->$k;
                } else {
                    return false;
                }
            }
            return $value === [] || self::deepEqual($v, $value[0], false);
        });
    }

    /** String matches "/regex/flags" (or contains $pattern when it is not a regex). */
    public function toMatch(string $pattern): void
    {
        $this->check('toMatch', $pattern, static fn($v): bool => is_string($v) && (Util::isRegex($pattern) ? preg_match($pattern, $v) === 1 : str_contains($v, $pattern)));
    }

    /** Every key in $expected exists in the value with an equal value (recursively). */
    public function toMatchObject(array $expected): void
    {
        $this->check('toMatchObject', $expected, static fn($v): bool => self::subset($v, $expected));
    }

    /** Value is a Closure that throws (optionally: an instance of $class / message containing $message). */
    public function toThrow(?string $classOrMessage = null): void
    {
        $this->check('toThrow', $classOrMessage ?? 'an exception', static function ($v) use ($classOrMessage): bool {
            if (!$v instanceof \Closure) {
                return false;
            }
            try {
                $v();
            } catch (\Throwable $e) {
                if ($classOrMessage === null) {
                    return true;
                }
                return $e instanceof $classOrMessage || str_contains($e->getMessage(), $classOrMessage);
            }
            return false;
        });
    }
}

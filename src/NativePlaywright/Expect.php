<?php
namespace NativePlaywright;

/**
 * Playwright's expect().
 *
 *   use function NativePlaywright\expect;
 *   expect($page->getByRole('heading'))->toHaveText('Welcome');
 *   expect($page)->toHaveURL('/\/dashboard$/');
 *   expect($page->locator('.spinner'))->not()->toBeVisible();
 *   Expect::soft($locator)->toHaveCount(3);   // collect instead of throwing
 *   Expect::poll(fn() => $api->get('/status')->status())->toBe(200);
 */
final class Expect
{
    /** Default assertion timeout in milliseconds (Playwright: 5000). */
    public static float $timeout = 5000;
    /** @var list<ExpectError> */
    private static array $softErrors = [];

    public static function that(mixed $actual, string $message = ''): LocatorAssertions|PageAssertions|APIResponseAssertions|GenericAssertions
    {
        return self::make($actual, $message, false);
    }

    /** Like that(), but failures are collected (see softErrors()) instead of thrown. */
    public static function soft(mixed $actual, string $message = ''): LocatorAssertions|PageAssertions|APIResponseAssertions|GenericAssertions
    {
        return self::make($actual, $message, true);
    }

    /** Re-run $fn until the matcher passes. options: timeout (ms), intervals (list of ms) */
    public static function poll(\Closure $fn, array $options = [], string $message = ''): GenericAssertions
    {
        return new GenericAssertions($fn, $message, false, false, $options, true);
    }

    /** options: timeout (ms) */
    public static function configure(array $options): void
    {
        if (isset($options['timeout'])) {
            self::$timeout = (float)$options['timeout'];
        }
    }

    private static function make(mixed $actual, string $message, bool $soft): LocatorAssertions|PageAssertions|APIResponseAssertions|GenericAssertions
    {
        if ($actual instanceof Locator) {
            return new LocatorAssertions($actual, $message, $soft, false);
        }
        if ($actual instanceof Page) {
            return new PageAssertions($actual, $message, $soft, false);
        }
        if ($actual instanceof Response || $actual instanceof APIResponse) {
            return new APIResponseAssertions($actual, $message, $soft, false);
        }
        return new GenericAssertions($actual, $message, $soft, false);
    }

    /** @return list<ExpectError> */
    public static function softErrors(): array
    {
        return self::$softErrors;
    }

    public static function clearSoftErrors(): void
    {
        self::$softErrors = [];
    }

    /** Throw if any soft assertion failed (then clear them). */
    public static function assertNoSoftErrors(): void
    {
        $errors = self::$softErrors;
        self::$softErrors = [];
        if ($errors !== []) {
            throw new ExpectError(count($errors) . " soft assertion(s) failed:\n\n" . implode("\n\n", array_map(static fn(ExpectError $e): string => $e->getMessage(), $errors)));
        }
    }

    /** @internal */
    public static function report(ExpectError $e, bool $soft): void
    {
        if ($soft) {
            self::$softErrors[] = $e;
            return;
        }
        throw $e;
    }

    /**
     * @internal expected string or "/regex/flags" -> matcher descriptor understood by PHP and the injected script.
     */
    public static function matcher(string $expected, bool $ignoreCase = false, bool $normalize = true): array
    {
        if (Util::isRegex($expected)) {
            $js = Locator::jsRegex($expected);
            $end = (int)strrpos($js, '/');
            $flags = substr($js, $end + 1);
            if ($ignoreCase && !str_contains($flags, 'i')) {
                $flags .= 'i';
            }
            return ['regex' => substr($js, 1, $end - 1), 'flags' => $flags];
        }
        return ['string' => $expected, 'ignoreCase' => $ignoreCase, 'normalize' => $normalize];
    }

    /** @internal PHP-side twin of expectMatch() in the injected script. */
    public static function matches(array $m, string $actual): bool
    {
        if (isset($m['regex'])) {
            $flags = preg_replace('/[^imsu]/', '', (string)($m['flags'] ?? ''));
            return preg_match('/' . str_replace('/', '\/', (string)$m['regex']) . '/' . $flags . 'u', $actual) === 1;
        }
        $a = $actual;
        $x = (string)$m['string'];
        if ($m['normalize'] ?? true) {
            $a = trim((string)preg_replace('/\s+/u', ' ', $a));
            $x = trim((string)preg_replace('/\s+/u', ' ', $x));
        }
        if ($m['ignoreCase'] ?? false) {
            $a = mb_strtolower($a);
            $x = mb_strtolower($x);
        }
        return ($m['substring'] ?? false) ? str_contains($a, $x) : $a === $x;
    }

    /** @internal */
    public static function show(mixed $v): string
    {
        if (is_string($v)) {
            return Util::isRegex($v) ? $v : (string)json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        if ($v instanceof \Closure) {
            return '<predicate>';
        }
        if (is_object($v)) {
            return get_class($v);
        }
        return (string)json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }
}

<?php
namespace NativePlaywright;

/**
 * Screenshot assertions (toHaveScreenshot): stable capture, baseline files, pixel comparison.
 *
 * Baselines live next to the calling test in "<test-file>-snapshots/<name>.png" unless options['path'] is given.
 * Missing baselines are written and the assertion fails once, like Playwright. Set update => true (or env
 * NATIVE_PLAYWRIGHT_UPDATE_SNAPSHOTS=1) to rewrite baselines.
 * Pixel comparison (threshold / maxDiffPixels / maxDiffPixelRatio) uses ext-gd; without gd images must be identical.
 */
final class Screenshots
{
    /** @var array<string, int> */
    private static array $counters = [];

    private static function baselinePath(string $name, array $options): string
    {
        if (isset($options['path'])) {
            return (string)$options['path'];
        }
        $caller = '';
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $f) {
            $file = (string)($f['file'] ?? '');
            if ($file !== '' && !str_starts_with($file, 'native_playwright://')) {
                $caller = $file;
                break;
            }
        }
        $dir = ($caller !== '' ? $caller : getcwd() . '/test.php') . '-snapshots';
        if ($name === '') {
            $key = $caller;
            self::$counters[$key] = (self::$counters[$key] ?? 0) + 1;
            $name = 'screenshot-' . self::$counters[$key];
        }
        if (!str_ends_with($name, '.png')) {
            $name .= '.png';
        }
        return $dir . '/' . $name;
    }

    /** @param \Closure(array): string $capture */
    public static function assertMatches(Assertions $a, Page $page, \Closure $capture, string $name, array $options, bool $isNot, bool $soft, string $message, string $subject): void
    {
        $path = self::baselinePath($name, $options);
        $timeout = (float)($options['timeout'] ?? Expect::$timeout);
        $shotOptions = array_intersect_key($options, array_flip(['fullPage', 'clip', 'omitBackground', 'scale']));
        $shotOptions['type'] = 'png';
        $update = !empty($options['update']) || (string)getenv('NATIVE_PLAYWRIGHT_UPDATE_SNAPSHOTS') === '1';

        $masks = self::applyMask($page, (array)($options['mask'] ?? []), (string)($options['maskColor'] ?? '#FF00FF'));
        $restore = self::freezeAnimations($page, ($options['animations'] ?? 'disabled') === 'disabled');
        try {
            // wait for two identical consecutive screenshots (page is stable)
            $deadline = microtime(true) + $timeout / 1000;
            $prev = $capture($shotOptions);
            $actual = $prev;
            while (microtime(true) < $deadline) {
                $page->waitForTimeout(100);
                $actual = $capture($shotOptions);
                if ($actual === $prev) {
                    break;
                }
                $prev = $actual;
            }
        } finally {
            $restore();
            self::removeMask($page, $masks);
        }

        if ($update || !is_file($path)) {
            $dir = dirname($path);
            if (!is_dir($dir)) {
                mkdir($dir, 0777, true);
            }
            file_put_contents($path, $actual);
            if ($update) {
                return;
            }
            $e = new ExpectError(($message !== '' ? "$message\n\n" : '') . "expect($subject).toHaveScreenshot() failed\n\nA baseline did not exist, wrote the actual screenshot to $path");
            Expect::report($e, $soft);
            return;
        }

        $baseline = (string)file_get_contents($path);
        [$same, $detail, $diffImage] = self::compare($baseline, $actual, $options);
        if ($same !== $isNot) {
            return;
        }
        $base = substr($path, 0, -4);
        file_put_contents($base . '-actual.png', $actual);
        if ($diffImage !== '') {
            file_put_contents($base . '-diff.png', $diffImage);
        }
        $not = $isNot ? '.not' : '';
        $e = new ExpectError(($message !== '' ? "$message\n\n" : '')
            . "expect($subject){$not}.toHaveScreenshot() failed\n\n$detail\nExpected: $path\nReceived: {$base}-actual.png"
            . ($diffImage !== '' ? "\nDiff:     {$base}-diff.png" : ''));
        Expect::report($e, $soft);
    }

    /** @return array{0: bool, 1: string, 2: string} [matches, detail, diff png] */
    public static function compare(string $expected, string $actual, array $options): array
    {
        if ($expected === $actual) {
            return [true, 'identical', ''];
        }
        if (!function_exists('imagecreatefromstring')) {
            return [false, 'Screenshots differ (install ext-gd for tolerant pixel comparison).', ''];
        }
        $a = @imagecreatefromstring($expected);
        $b = @imagecreatefromstring($actual);
        if ($a === false || $b === false) {
            return [false, 'Cannot decode screenshots.', ''];
        }
        $w = imagesx($a);
        $h = imagesy($a);
        if ($w !== imagesx($b) || $h !== imagesy($b)) {
            return [false, sprintf('Expected an image %dpx by %dpx, received %dpx by %dpx.', $w, $h, imagesx($b), imagesy($b)), ''];
        }
        $threshold = (float)($options['threshold'] ?? 0.2);
        $maxDelta = 35215 * $threshold * $threshold;
        $diff = imagecreatetruecolor($w, $h);
        $red = imagecolorallocate($diff, 255, 0, 0);
        $count = 0;
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $p = imagecolorat($a, $x, $y);
                $q = imagecolorat($b, $x, $y);
                if ($p === $q) {
                    $g = (int)((((($p >> 16) & 255) + (($p >> 8) & 255) + ($p & 255)) / 3) * 0.3 + 178);
                    imagesetpixel($diff, $x, $y, ($g << 16) | ($g << 8) | $g);
                    continue;
                }
                // pixelmatch YIQ distance
                $dr = (($p >> 16) & 255) - (($q >> 16) & 255);
                $dg = (($p >> 8) & 255) - (($q >> 8) & 255);
                $db = ($p & 255) - ($q & 255);
                $yy = $dr * 0.29889531 + $dg * 0.58662247 + $db * 0.11448223;
                $ii = $dr * 0.59597799 - $dg * 0.27417610 - $db * 0.32180189;
                $qq = $dr * 0.21147017 - $dg * 0.52261711 + $db * 0.31114694;
                $delta = 0.5053 * $yy * $yy + 0.299 * $ii * $ii + 0.1957 * $qq * $qq;
                if ($delta > $maxDelta) {
                    $count++;
                    imagesetpixel($diff, $x, $y, $red);
                }
            }
        }
        $total = $w * $h;
        $maxPixels = isset($options['maxDiffPixels']) ? (int)$options['maxDiffPixels'] : null;
        $maxRatio = isset($options['maxDiffPixelRatio']) ? (float)$options['maxDiffPixelRatio'] : null;
        $ok = $count === 0
            || ($maxPixels !== null && $count <= $maxPixels && ($maxRatio === null || $count / $total <= $maxRatio))
            || ($maxPixels === null && $maxRatio !== null && $count / $total <= $maxRatio);
        ob_start();
        imagepng($diff);
        $png = (string)ob_get_clean();
        return [$ok, sprintf('%d pixels (ratio %.4f of all image pixels) are different.', $count, $count / $total), $ok ? '' : $png];
    }

    private static function freezeAnimations(Page $page, bool $enabled): \Closure
    {
        if (!$enabled) {
            return static function (): void {
            };
        }
        try {
            $page->evaluate('() => { const s = document.createElement("style"); s.id = "__pwlite_freeze";'
                . ' s.textContent = "*,*::before,*::after{animation-play-state:paused!important;transition:none!important;caret-color:transparent!important}";'
                . ' (document.head || document.documentElement).appendChild(s);'
                . ' for (const a of document.getAnimations ? document.getAnimations() : []) { try { a.finish(); } catch (e) { a.pause(); } } }');
        } catch (Exception $e) {
        }
        return static function () use ($page): void {
            try {
                $page->evaluate('() => document.getElementById("__pwlite_freeze")?.remove()');
            } catch (Exception $e) {
            }
        };
    }

    /** @param list<Locator> $locators */
    private static function applyMask(Page $page, array $locators, string $color): int
    {
        $boxes = [];
        foreach ($locators as $l) {
            foreach ($l->all() as $one) {
                $b = $one->boundingBox(['timeout' => 1000]);
                if ($b !== null) {
                    $boxes[] = $b;
                }
            }
        }
        if ($boxes === []) {
            return 0;
        }
        $page->evaluate('([boxes, color]) => { for (const b of boxes) { const d = document.createElement("div"); d.className = "__pwlite_mask";'
            . ' Object.assign(d.style, { position: "absolute", left: (b.x + scrollX) + "px", top: (b.y + scrollY) + "px", width: b.width + "px", height: b.height + "px",'
            . ' background: color, zIndex: 2147483647, pointerEvents: "none" }); document.documentElement.appendChild(d); } }', [$boxes, $color]);
        return count($boxes);
    }

    private static function removeMask(Page $page, int $count): void
    {
        if ($count === 0) {
            return;
        }
        try {
            $page->evaluate('() => document.querySelectorAll(".__pwlite_mask").forEach(e => e.remove())');
        } catch (Exception $e) {
        }
    }
}

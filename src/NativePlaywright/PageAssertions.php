<?php
namespace NativePlaywright;

/** expect(Page) matchers. */
final class PageAssertions extends Assertions
{
    private function page(): Page
    {
        /** @var Page $p */
        $p = $this->actual;
        return $p;
    }

    protected function subject(): string
    {
        return 'page';
    }

    protected function tracePage(): ?Page
    {
        return $this->page();
    }

    protected function sleep(float $ms): void
    {
        $this->page()->waitForTimeout($ms);
    }

    /** options: timeout */
    public function toHaveTitle(string $expected, array $options = []): void
    {
        $page = $this->page();
        $m = Expect::matcher($expected, false, true);
        $this->assertRetrying('toHaveTitle', $expected, $options, static function () use ($page, $m): array {
            try {
                $t = $page->title();
            } catch (Exception $e) {
                return ['pass' => false, 'received' => '<navigating>'];
            }
            return ['pass' => Expect::matches($m, $t), 'received' => $t];
        });
    }

    /**
     * $expected: exact URL (relative URLs resolve against baseURL), "/regex/flags", or Closure(string $url): bool.
     * options: ignoreCase, timeout
     */
    public function toHaveURL(string|\Closure $expected, array $options = []): void
    {
        $page = $this->page();
        $ic = (bool)($options['ignoreCase'] ?? false);
        $m = null;
        if (is_string($expected)) {
            $exp = Util::isRegex($expected) ? $expected : Util::resolveUrl($page->context()->baseURL(), $expected);
            $m = Expect::matcher($exp, $ic, false);
        }
        $this->assertRetrying('toHaveURL', $expected, $options, static function () use ($page, $m, $expected): array {
            $u = $page->url();
            $pass = $m === null ? (bool)$expected($u) : Expect::matches($m, $u);
            return ['pass' => $pass, 'received' => $u];
        });
    }

    /**
     * Compare a screenshot with the stored baseline (written on first run).
     * $name: file name of the baseline (default: derived from the calling test).
     * options: path (baseline file), fullPage, clip, mask (list<Locator>), maxDiffPixels, maxDiffPixelRatio,
     *          threshold (0..1, default 0.2), animations ('disabled'), timeout, update (bool)
     */
    public function toHaveScreenshot(string $name = '', array $options = []): void
    {
        $page = $this->page();
        Screenshots::assertMatches($this, $page, static fn(array $o): string => $page->screenshot($o), $name, $options, $this->isNot, $this->soft, $this->message, $this->subject());
    }
}

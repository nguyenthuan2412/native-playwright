<?php
namespace NativePlaywright;

/** expect(Locator) matchers. All retry until they pass or `timeout` (ms) expires. */
final class LocatorAssertions extends Assertions
{
    private function locator(): Locator
    {
        /** @var Locator $l */
        $l = $this->actual;
        return $l;
    }

    protected function subject(): string
    {
        return 'locator(' . Expect::show($this->locator()->selector()) . ')';
    }

    protected function tracePage(): ?Page
    {
        return $this->locator()->page();
    }

    protected function sleep(float $ms): void
    {
        $this->locator()->page()->waitForTimeout($ms);
    }

    private function run(string $matcher, string $op, array $opts, mixed $expected, array $options, bool $invert = false): void
    {
        $loc = $this->locator();
        $this->assertRetrying($matcher, $expected, $options, static function () use ($loc, $op, $opts, $invert): array {
            $r = $loc->expectState($op, $opts);
            if ($invert) {
                $r['pass'] = !($r['pass'] ?? false);
                if (!empty($r['missing']) && $op === 'visible') {
                    $r['pass'] = true; // a missing element is hidden
                }
            }
            return $r;
        });
    }

    /** @param string|list<string> $expected */
    private static function textMatchers(string|array $expected, array $options): array
    {
        $ic = (bool)($options['ignoreCase'] ?? false);
        if (is_array($expected)) {
            return ['list' => true, 'expected' => array_map(static fn($e): array => Expect::matcher((string)$e, $ic), array_values($expected))];
        }
        return ['expected' => Expect::matcher($expected, $ic)];
    }

    // ------------------------------------------------------------ state

    /** options: attached (bool), timeout */
    public function toBeAttached(array $options = []): void
    {
        $this->run('toBeAttached', 'attached', [], null, $options, ($options['attached'] ?? true) === false);
    }

    /** options: visible (bool), timeout */
    public function toBeVisible(array $options = []): void
    {
        $this->run('toBeVisible', 'visible', [], null, $options, ($options['visible'] ?? true) === false);
    }

    public function toBeHidden(array $options = []): void
    {
        $this->run('toBeHidden', 'visible', [], null, $options, true);
    }

    /** options: enabled (bool), timeout */
    public function toBeEnabled(array $options = []): void
    {
        $this->run('toBeEnabled', 'enabled', [], null, $options, ($options['enabled'] ?? true) === false);
    }

    public function toBeDisabled(array $options = []): void
    {
        $this->run('toBeDisabled', 'enabled', [], null, $options, true);
    }

    /** options: checked (bool), indeterminate (bool), timeout */
    public function toBeChecked(array $options = []): void
    {
        $this->run('toBeChecked', 'checked', ['checked' => $options['checked'] ?? true, 'indeterminate' => (bool)($options['indeterminate'] ?? false)], null, $options);
    }

    /** options: editable (bool), timeout */
    public function toBeEditable(array $options = []): void
    {
        $this->run('toBeEditable', 'editable', [], null, $options, ($options['editable'] ?? true) === false);
    }

    public function toBeEmpty(array $options = []): void
    {
        $this->run('toBeEmpty', 'empty', [], null, $options);
    }

    public function toBeFocused(array $options = []): void
    {
        $this->run('toBeFocused', 'focused', [], null, $options);
    }

    /** options: ratio (0..1), timeout */
    public function toBeInViewport(array $options = []): void
    {
        $this->run('toBeInViewport', 'inViewport', ['ratio' => (float)($options['ratio'] ?? 0)], null, $options);
    }

    // ------------------------------------------------------------ content

    /**
     * Full text match (whitespace-normalized). A list checks every matching element in order.
     * @param string|list<string> $expected  string or "/regex/flags"
     * options: ignoreCase, useInnerText, timeout
     */
    public function toHaveText(string|array $expected, array $options = []): void
    {
        $o = self::textMatchers($expected, $options) + ['useInnerText' => (bool)($options['useInnerText'] ?? false)];
        $this->run('toHaveText', 'text', $o, $expected, $options);
    }

    /** Substring match. options: ignoreCase, useInnerText, timeout */
    public function toContainText(string|array $expected, array $options = []): void
    {
        $o = self::textMatchers($expected, $options) + ['useInnerText' => (bool)($options['useInnerText'] ?? false)];
        $this->run('toContainText', 'containText', $o, $expected, $options);
    }

    public function toHaveValue(string $expected, array $options = []): void
    {
        $this->run('toHaveValue', 'value', ['expected' => Expect::matcher($expected, false, false)], $expected, $options);
    }

    /** @param list<string> $expected selected values of a <select multiple> */
    public function toHaveValues(array $expected, array $options = []): void
    {
        $m = array_map(static fn($e): array => Expect::matcher((string)$e, false, false), array_values($expected));
        $this->run('toHaveValues', 'values', ['expected' => $m], $expected, $options);
    }

    /** Without $value: the attribute must exist. options: ignoreCase, timeout */
    public function toHaveAttribute(string $name, ?string $value = null, array $options = []): void
    {
        $o = ['name' => $name];
        if ($value !== null) {
            $o['expected'] = Expect::matcher($value, (bool)($options['ignoreCase'] ?? false), false);
        }
        $this->run('toHaveAttribute', 'attribute', $o, $value === null ? $name : [$name => $value], $options);
    }

    /** Full class attribute match (or one per element for a list). */
    public function toHaveClass(string|array $expected, array $options = []): void
    {
        $o = is_array($expected)
            ? ['list' => true, 'expected' => array_map(static fn($e): array => Expect::matcher((string)$e, false, true), array_values($expected))]
            : ['expected' => Expect::matcher($expected, false, true)];
        $this->run('toHaveClass', 'class', $o, $expected, $options);
    }

    /** The element has all of these classes ("a b" or ['a', 'b']). */
    public function toContainClass(string|array $expected, array $options = []): void
    {
        $classes = is_array($expected) ? $expected : preg_split('/\s+/', trim($expected));
        $this->run('toContainClass', 'containClass', ['expected' => array_values(array_filter((array)$classes))], $expected, $options);
    }

    public function toHaveCSS(string $name, string $value, array $options = []): void
    {
        $this->run('toHaveCSS', 'css', ['name' => $name, 'expected' => Expect::matcher($value, false, false)], [$name => $value], $options);
    }

    public function toHaveId(string $id, array $options = []): void
    {
        $this->run('toHaveId', 'id', ['expected' => Expect::matcher($id, false, false)], $id, $options);
    }

    public function toHaveCount(int $count, array $options = []): void
    {
        $this->run('toHaveCount', 'count', ['expected' => $count], $count, $options);
    }

    public function toHaveJSProperty(string $name, mixed $value, array $options = []): void
    {
        $this->run('toHaveJSProperty', 'jsProperty', ['name' => $name, 'expected' => $value], [$name => $value], $options);
    }

    public function toHaveRole(string $role, array $options = []): void
    {
        $this->run('toHaveRole', 'role', ['expected' => Expect::matcher($role, false, false)], $role, $options);
    }

    /** options: ignoreCase, timeout */
    public function toHaveAccessibleName(string $name, array $options = []): void
    {
        $this->run('toHaveAccessibleName', 'accessibleName', ['expected' => Expect::matcher($name, (bool)($options['ignoreCase'] ?? false))], $name, $options);
    }

    public function toHaveAccessibleDescription(string $description, array $options = []): void
    {
        $this->run('toHaveAccessibleDescription', 'accessibleDescription', ['expected' => Expect::matcher($description, (bool)($options['ignoreCase'] ?? false))], $description, $options);
    }

    public function toHaveAccessibleErrorMessage(string $message, array $options = []): void
    {
        $this->run('toHaveAccessibleErrorMessage', 'accessibleErrorMessage', ['expected' => Expect::matcher($message, (bool)($options['ignoreCase'] ?? false))], $message, $options);
    }

    /**
     * ARIA snapshot template, e.g.
     *   - heading "Welcome" [level=1]
     *   - list:
     *     - listitem: Apple
     * Partial: nodes not mentioned in the template are ignored.
     */
    public function toMatchAriaSnapshot(string $template, array $options = []): void
    {
        $this->run('toMatchAriaSnapshot', 'ariaSnapshot', ['template' => $template], $template, $options);
    }

    /** See PageAssertions::toHaveScreenshot(). */
    public function toHaveScreenshot(string $name = '', array $options = []): void
    {
        Screenshots::assertMatches($this, $this->locator()->page(), fn(array $o): string => $this->locator()->screenshot($o), $name, $options, $this->isNot, $this->soft, $this->message, $this->subject());
    }
}

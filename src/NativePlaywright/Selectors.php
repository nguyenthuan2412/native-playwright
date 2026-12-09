<?php
namespace NativePlaywright;

/**
 * Custom selector engines (Playwright selectors.register).
 *
 *   Playwright::selectors()->register('tag', '({
 *       query(root, selector) { return root.querySelector(selector); },
 *       queryAll(root, selector) { return Array.from(root.querySelectorAll(selector)); }
 *   })');
 *   $page->locator('tag=button')->click();
 *
 * Engines run in the isolated utility world (they see the DOM, not the page's JavaScript globals).
 */
final class Selectors
{
    private static ?Selectors $instance = null;
    /** @var array<string, string> */
    private static array $engines = [];

    private const BUILTIN = ['css', 'text', 'xpath', 'id', 'data-testid', 'data-test-id', 'data-test', 'role', 'nth', 'visible'];

    /** @internal */
    public static function instance(): Selectors
    {
        return self::$instance ??= new Selectors();
    }

    /**
     * @param string|array $script JS expression evaluating to { query(root, selector), queryAll(root, selector) }
     *                             (or a function returning it), or ['path' => file] / ['content' => js]
     */
    public function register(string $name, string|array $script, array $options = []): void
    {
        if (preg_match('/^[a-zA-Z_0-9-]+$/', $name) !== 1) {
            throw new Exception('Selector engine name may only contain [a-zA-Z0-9_] characters');
        }
        if (in_array(strtolower($name), self::BUILTIN, true) || str_starts_with($name, 'internal')) {
            throw new Exception("\"$name\" is a predefined selector engine");
        }
        if (isset(self::$engines[$name])) {
            throw new Exception("\"$name\" selector engine has been already registered");
        }
        $src = is_array($script)
            ? (isset($script['path']) ? (string)file_get_contents((string)$script['path']) : (string)($script['content'] ?? ''))
            : $script;
        self::$engines[$name] = trim(rtrim(trim($src), ';'));
    }

    /** Attribute used by getByTestId() (default data-testid). */
    public function setTestIdAttribute(string $attribute): void
    {
        Locator::$testIdAttribute = $attribute;
    }

    /** @internal @return array<string, string> */
    public static function engines(): array
    {
        return self::$engines;
    }
}

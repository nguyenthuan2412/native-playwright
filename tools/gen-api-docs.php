<?php
/**
 * Generates docs/API.md (the API reference) from stubs/native_playwright.php by reflection.
 * Internal classes and members marked @internal are left out.
 *   php -n tools/gen-api-docs.php
 */
declare(strict_types=1);

$root = dirname(__DIR__);
require "$root/stubs/native_playwright.php";

const SKIP = ['Transport', 'BlockingTransport', 'SwooleTransport', 'Waiter', 'Connection', 'WebSocketConnection', 'CdpConnection',
    'Injected', 'Util', 'Native\\Pipe', 'Har', 'RouteHandler', 'Screenshots', 'CookieJar', 'EventEmitter', 'Assertions'];
/** Our class => Playwright docs page (methods without a docblock link to Playwright's description). */
const PW_DOCS = ['Playwright' => 'playwright', 'BrowserType' => 'browsertype', 'Browser' => 'browser', 'BrowserContext' => 'browsercontext',
    'Page' => 'page', 'Frame' => 'frame', 'Locator' => 'locator', 'FrameLocator' => 'framelocator', 'ElementHandle' => 'elementhandle',
    'JSHandle' => 'jshandle', 'Keyboard' => 'keyboard', 'Mouse' => 'mouse', 'Touchscreen' => 'touchscreen', 'Selectors' => 'selectors',
    'LocatorAssertions' => 'locatorassertions', 'PageAssertions' => 'pageassertions', 'APIResponseAssertions' => 'apiresponseassertions',
    'GenericAssertions' => 'genericassertions', 'Request' => 'request', 'Response' => 'response', 'Route' => 'route',
    'WebSocket' => 'websocket', 'WebSocketRoute' => 'websocketroute', 'APIRequest' => 'apirequest', 'APIRequestContext' => 'apirequestcontext',
    'APIResponse' => 'apiresponse', 'ConsoleMessage' => 'consolemessage', 'Dialog' => 'dialog', 'Download' => 'download',
    'FileChooser' => 'filechooser', 'Worker' => 'worker', 'Video' => 'video', 'CDPSession' => 'cdpsession', 'Tracing' => 'tracing',
    'Clock' => 'clock', 'Coverage' => 'coverage', 'Accessibility' => 'accessibility', 'TimeoutError' => 'timeouterror'];
const GROUPS = [
    'Entry points' => ['Playwright', 'BrowserType', 'Browser', 'BrowserContext', 'Page', 'Frame'],
    'Locating and acting' => ['Locator', 'FrameLocator', 'ElementHandle', 'JSHandle', 'Keyboard', 'Mouse', 'Touchscreen', 'Selectors'],
    'Assertions' => ['Expect', 'LocatorAssertions', 'PageAssertions', 'APIResponseAssertions', 'GenericAssertions', 'ExpectError'],
    'Network' => ['Request', 'Response', 'Route', 'WebSocket', 'WebSocketRoute', 'APIRequest', 'APIRequestContext', 'APIResponse'],
    'Events and objects' => ['ConsoleMessage', 'Dialog', 'Download', 'FileChooser', 'JSError', 'Worker', 'Video', 'CDPSession'],
    'Tools' => ['Tracing', 'Clock', 'Coverage', 'Accessibility'],
    'Errors' => ['Exception', 'TimeoutError'],
];

$classes = [];
foreach (get_declared_classes() as $c) {
    if (str_starts_with($c, 'NativePlaywright\\')) {
        $short = substr($c, strlen('NativePlaywright\\'));
        if (!in_array($short, SKIP, true) && !isInternal((string)(new ReflectionClass($c))->getDocComment())) {
            $classes[$short] = $c;
        }
    }
}
$grouped = [];
foreach (GROUPS as $g => $names) {
    foreach ($names as $n) {
        if (isset($classes[$n])) {
            $grouped[$g][] = $n;
            unset($classes[$n]);
        }
    }
}
if ($classes) {
    ksort($classes);
    $grouped['Other'] = array_keys($classes);
}

$md = "# API reference\n\n";
$md .= "Generated from the extension's stubs by `tools/gen-api-docs.php`; do not edit by hand.\n";
$md .= "Options are PHP arrays with the same keys as Playwright's JavaScript option objects; durations are milliseconds.\n";
$md .= "Everything lives in the `NativePlaywright` namespace.\n\n";
$md .= "- [`expect()`](#function-expect)\n";
foreach ($grouped as $g => $names) {
    $md .= "- **$g**: " . implode(', ', array_map(static fn($n) => "[$n](#" . strtolower($n) . ')', $names)) . "\n";
}
$md .= "\n## Function expect()\n\n```php\nfunction expect(mixed \$actual, string \$message = ''): LocatorAssertions|PageAssertions|APIResponseAssertions|GenericAssertions\n```\n\n";
$md .= "Returns the matchers for the value: `Locator` → [LocatorAssertions](#locatorassertions), `Page` → [PageAssertions](#pageassertions), "
    . "`APIResponse` → [APIResponseAssertions](#apiresponseassertions), anything else → [GenericAssertions](#genericassertions). "
    . "Import it with `use function NativePlaywright\\expect;`.\n\n";

foreach ($grouped as $g => $names) {
    foreach ($names as $n) {
        $md .= classDoc($n, new ReflectionClass('NativePlaywright\\' . $n));
    }
}
@mkdir("$root/docs", 0777, true);
file_put_contents("$root/docs/API.md", $md);
fwrite(STDOUT, 'docs/API.md: ' . array_sum(array_map('count', $grouped)) . " classes\n");

function isInternal(string $doc): bool
{
    return str_contains($doc, '@internal');
}

/** Docblock text without the comment markers and @tags. */
function docText(string $doc): string
{
    if ($doc === '') {
        return '';
    }
    $doc = preg_replace('#^/\*\*|\*/$#', '', $doc);
    $lines = array_map(static fn($l) => preg_replace('/^\s*\* ?/', '', $l), explode("\n", (string)$doc));
    $out = [];
    foreach ($lines as $l) {
        if (preg_match('/^@(var|param|return|template|internal)\b/', trim($l))) {
            continue;
        }
        $out[] = rtrim($l);
    }
    return trim(implode("\n", $out));
}

function typeName(?ReflectionType $t): string
{
    if ($t === null) {
        return '';
    }
    return str_replace('NativePlaywright\\', '', (string)$t);
}

function signature(ReflectionMethod $m): string
{
    $ps = [];
    foreach ($m->getParameters() as $p) {
        $s = ($p->hasType() ? typeName($p->getType()) . ' ' : '') . ($p->isVariadic() ? '...' : '') . '$' . $p->getName();
        if ($p->isDefaultValueAvailable()) {
            $d = $p->getDefaultValue();
            $s .= ' = ' . (is_array($d) ? '[]' : var_export($d, true));
            $s = str_replace("= NULL", '= null', $s);
        }
        $ps[] = $s;
    }
    $ret = $m->hasReturnType() ? ': ' . typeName($m->getReturnType()) : '';
    return ($m->isStatic() ? 'static ' : '') . $m->getName() . '(' . implode(', ', $ps) . ')' . $ret;
}

function classDoc(string $name, ReflectionClass $c): string
{
    $md = "## $name\n\n";
    $parent = $c->getParentClass();
    if ($parent && !in_array(substr($parent->getName(), 17), SKIP, true)) {
        $md .= '_extends [' . substr($parent->getName(), 17) . '](#' . strtolower(substr($parent->getName(), 17)) . ")_\n\n";
    }
    $d = docText((string)$c->getDocComment());
    if ($d !== '') {
        $md .= $d . "\n\n";
    }
    $props = array_filter($c->getProperties(ReflectionProperty::IS_PUBLIC), static fn($p) => $p->getDeclaringClass()->getName() === $c->getName() && !isInternal((string)$p->getDocComment()) && $p->isReadOnly());
    if ($props) {
        $md .= "| Property | Type |\n|---|---|\n";
        foreach ($props as $p) {
            $md .= '| `$' . $p->getName() . '` | `' . typeName($p->getType()) . "` |\n";
        }
        $md .= "\n";
    }
    $methods = [];
    foreach ($c->getMethods(ReflectionMethod::IS_PUBLIC) as $m) {
        $own = $m->getDeclaringClass()->getName() === $c->getName()
            || in_array(substr($m->getDeclaringClass()->getName(), 17), ['EventEmitter', 'Assertions'], true);
        if (!$own || $m->getName() === '__construct' || str_starts_with($m->getName(), '__') || isInternal((string)$m->getDocComment())) {
            continue;
        }
        $methods[$m->getName()] = $m;
    }
    if (!$methods) {
        return $md;
    }
    $md .= "| Method | Description |\n|---|---|\n";
    foreach ($methods as $m) {
        $text = docText((string)$m->getDocComment());
        $text = str_replace(["\n", '|'], [' ', '\\|'], $text);
        if (isset(PW_DOCS[$name])) {
            $pw = PW_DOCS[$name];
            $link = "[Playwright](https://playwright.dev/docs/api/class-$pw#$pw-" . strtolower($m->getName()) . ')';
            $text = $text === '' ? "Same as $link" : "$text ($link)";
        }
        $md .= '| `' . str_replace('|', '\\|', signature($m)) . '` | ' . $text . " |\n";
    }
    return $md . "\n";
}

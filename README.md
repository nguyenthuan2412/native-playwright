# Native Playwright

[![CI](https://github.com/nguyenthuan2412/native-playwright/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/nguyenthuan2412/native-playwright/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/nguyenthuan2412/native-playwright)](https://github.com/nguyenthuan2412/native-playwright/releases)
[![Packagist](https://img.shields.io/packagist/v/nguyenthuan2412/native-playwright)](https://packagist.org/packages/nguyenthuan2412/native-playwright)
![PHP](https://img.shields.io/badge/php-8.1%20%E2%80%93%208.6-777bb4)
[![License](https://img.shields.io/badge/license-Apache--2.0-blue)](LICENSE)

**English** | [Tiếng Việt](README.vi.md)

**Playwright-style browser automation for PHP: no Node.js, works in Swoole coroutines.**

Native Playwright is a native PHP extension. The browser process and the pipe are handled in C; the Playwright API is written in PHP and embedded inside the extension, the same way Swoole ships its library. It drives Chromium directly over the Chrome DevTools Protocol (CDP), with no intermediate process.

- **The full Playwright API for Chromium**: `Locator`, `getByRole`, auto-waiting, `route`, `expect()` assertions, API testing, tracing for the Trace Viewer, video, HAR, `clock`, WebSocket routing… mirror Playwright, so existing code ports easily.
- **No Node.js**: no driver process, just PHP and Chromium.
- **Lightweight and fast**: the driver uses about 21 MB, compared with about 120 MB for Playwright on Node; total RAM is about 33% lower, and most calls are 2–4× faster (see [bench/RESULTS.md](bench/RESULTS.md)).
- **Swoole support**: coroutines are detected automatically, so many pages can run concurrently on one worker without blocking the event loop.
- **Requirements**: PHP 8.1 – 8.6, NTS or ZTS, Linux or macOS. No other libraries.

---

## Table of contents

1. [Installation](#1-installation)
2. [Quick start](#2-quick-start)
3. [Core concepts](#3-core-concepts)
4. [Usage guide](#4-usage-guide)
   - [Launching the browser](#41-launching-the-browser)
   - [Contexts and emulation](#42-contexts-and-emulation)
   - [Navigation](#43-navigation)
   - [Finding elements with locators](#44-finding-elements-with-locators)
   - [Actions](#45-actions)
   - [Reading data and waiting](#46-reading-data-and-waiting)
   - [Running JavaScript](#47-running-javascript)
   - [Keyboard, mouse, touch](#48-keyboard-mouse-touch)
   - [Iframes](#49-iframes)
   - [Network: monitoring and interception](#410-network-monitoring-and-interception)
   - [Events](#411-events)
   - [Dialogs, popups, downloads, uploads](#412-dialogs-popups-downloads-uploads)
   - [Screenshots and PDF](#413-screenshots-and-pdf)
   - [Cookies and storage state](#414-cookies-and-storage-state)
   - [Calling PHP from the page](#415-calling-php-from-the-page)
   - [Timeouts and errors](#416-timeouts-and-errors)
   - [Raw CDP access](#417-raw-cdp-access)
   - [Assertions with expect()](#418-assertions-with-expect)
   - [API testing](#419-api-testing-apirequestcontext)
   - [Tracing](#420-tracing-playwright-trace-viewer)
   - [Video recording](#421-video-recording)
   - [HAR: record and replay](#422-har-record-and-replay)
   - [Fake time](#423-fake-time-clock)
   - [WebSockets](#424-websockets)
   - [Workers and service workers](#425-workers-and-service-workers)
   - [Overlays: locator handlers](#426-overlays-locator-handlers)
   - [Coverage, accessibility, performance](#427-coverage-accessibility-performance)
   - [Attaching to a running Chrome](#428-attaching-to-a-running-chrome-connectovercdp)
5. [Using with Swoole](#5-using-with-swoole)
6. [Migrating from Playwright (JS)](#6-migrating-from-playwright-js)
7. [Performance](#7-performance)
8. [Architecture](#8-architecture)
9. [Current limitations](#9-current-limitations)
10. [Troubleshooting](#10-troubleshooting)
11. [Development](#11-development)

---

## 1. Installation

### Requirements

| Component | Version |
|---|---|
| PHP | 8.1 – 8.6; NTS or ZTS |
| Chromium | `chrome-headless-shell` (recommended), Chromium or Google Chrome |
| Swoole | 5.1 or 6.x (optional, only needed for coroutines) |
| Optional | `ext-zip` (tracing, HAR `.zip`), `ext-gd` (`toHaveScreenshot`), `ext-pcntl` (closing the browser on signals), `ffmpeg` (video recording) |
| Build tools | C compiler and `phpize` (Debian/Ubuntu: `build-essential` and your PHP's `-dev` package) |

### Install with PIE (recommended)

[PIE](https://github.com/php/pie) is the official PHP extension installer. It builds the extension for your exact PHP version and enables it in `php.ini`:

```bash
pie install nguyenthuan2412/native-playwright
```

Then install Chrome: see [Installing Chrome](#installing-chrome).

### Install with PECL

Each [GitHub release](https://github.com/nguyenthuan2412/native-playwright/releases) ships a PECL package:

```bash
curl -fsSLO https://github.com/nguyenthuan2412/native-playwright/releases/download/v1.0.2/native_playwright-1.0.2.tgz
pecl install ./native_playwright-1.0.2.tgz
echo "extension=native_playwright" > "$(php-config --ini-dir)/native_playwright.ini"
```

### Build from source

The `ext/` directory is a standard phpize source tree:

```bash
cd ext
phpize
./configure
make -j"$(nproc)"
sudo make install
```

Verify:

```bash
php --ri native_playwright
```

The extension depends only on PHP itself (the `json` and `spl` extensions, which are always present).

### Configuration (php.ini)

| Setting | Default | Description |
|---|---|---|
| `native_playwright.enable_library` | `1` | Load the embedded Playwright API (PHP). Leave it on |
| `native_playwright.library_path` | empty | Load the PHP library from this directory instead of the embedded copy (for developing the library without rebuilding the extension) |

### IDE autocompletion

The API is embedded in the extension, so IDEs need stubs to see it. Copy [stubs/native_playwright.php](stubs/native_playwright.php) (also attached to every [GitHub release](https://github.com/nguyenthuan2412/native-playwright/releases)) anywhere in your project (it is never loaded at runtime), or point your tools at it:

- **PhpStorm / Intelephense (VS Code)**: keep the file inside the project; both index it automatically.
- **PHPStan**: `parameters: { stubFiles: [stubs/native_playwright.php] }`
- **Psalm**: `<stubs><file name="stubs/native_playwright.php"/></stubs>`

The full API reference is in [docs/API.md](docs/API.md).

### Installing Chrome

PIE and PECL install **only the extension**. Native Playwright also needs a Chrome binary on the machine. Install one (option A, B or C), find where it is, and give that path to Native Playwright.

#### Option A: Debian, or Debian-based Docker images (recommended)

```bash
sudo apt-get install -y chromium-headless-shell
```

This installs `/usr/lib/chromium/chromium-headless-shell`, which Native Playwright finds on its own, so there is nothing else to configure. It works on x86_64 and arm64. The official `php:*` Docker images are Debian-based:

```dockerfile
FROM php:8.5-cli
RUN apt-get update && apt-get install -y --no-install-recommends chromium-headless-shell
```

#### Option B: Chrome for Testing (Ubuntu, other Linux x86_64, macOS)

Google publishes `chrome-headless-shell` builds at <https://googlechromelabs.github.io/chrome-for-testing/>. In the **Stable** section, copy the `chrome-headless-shell` URL for your platform (`linux64`, `mac-arm64` or `mac-x64`), then download and unzip it:

```bash
cd /opt
sudo curl -fsSLO "<URL copied from the page>"
sudo unzip -q chrome-headless-shell-linux64.zip      # mac: chrome-headless-shell-mac-arm64.zip
# binary: /opt/chrome-headless-shell-linux64/chrome-headless-shell
```

If Node.js is available, this one command does the same and prints the path at the end:

```bash
npx @puppeteer/browsers install chrome-headless-shell@stable
```

On **Ubuntu** the browser also needs some system libraries (package names for Ubuntu 24.04; on 22.04 drop the `t64` suffix):

```bash
sudo apt-get install -y libnss3 libnspr4 libatk1.0-0t64 libatk-bridge2.0-0t64 libcups2t64 libdrm2 \
  libxkbcommon0 libxcomposite1 libxdamage1 libxfixes3 libxrandr2 libgbm1 libasound2t64 \
  libatspi2.0-0t64 libpango-1.0-0 libcairo2 libxshmfence1 fonts-liberation
```

To check, run `ldd /path/to/chrome-headless-shell | grep "not found"`. If it prints nothing, no library is missing.

Chrome for Testing has no Linux arm64 build. On arm64, use option A.

#### Option C: Google Chrome or Chromium you already have

A normal Chrome or Chromium install works as well, but it uses about 3× more RAM than `chrome-headless-shell` (see [Performance](#7-performance)).

#### Finding the path

| Installed with | How to find the binary |
|---|---|
| `apt install chromium-headless-shell` | `/usr/lib/chromium/chromium-headless-shell` (or `dpkg -L chromium-headless-shell`) |
| Chrome for Testing zip | the folder you unzipped into, or `find / -name chrome-headless-shell -type f 2>/dev/null` |
| `npx @puppeteer/browsers` | printed on the last line of the install command |
| Google Chrome on Linux | `which google-chrome` |
| Google Chrome on macOS | `/Applications/Google Chrome.app/Contents/MacOS/Google Chrome` |

Check that the path works:

```bash
"/opt/chrome-headless-shell-linux64/chrome-headless-shell" --version
```

#### Giving the path to Native Playwright

Pass it when launching:

```php
$browser = Playwright::chromium()->launch([
    'executablePath' => '/opt/chrome-headless-shell-linux64/chrome-headless-shell',
]);
```

Or set it once for the whole application with an environment variable:

```bash
export NATIVE_PLAYWRIGHT_CHROME=/opt/chrome-headless-shell-linux64/chrome-headless-shell
```

| Where your PHP runs | How to set the variable |
|---|---|
| CLI / Swoole server | `export NATIVE_PLAYWRIGHT_CHROME=...` before starting PHP |
| PHP-FPM | `env[NATIVE_PLAYWRIGHT_CHROME] = /path/...` in the pool config (e.g. `www.conf`) |
| Docker | `ENV NATIVE_PLAYWRIGHT_CHROME=/path/...` in the Dockerfile |

Native Playwright picks the browser in this order:

1. The `executablePath` launch option
2. The `NATIVE_PLAYWRIGHT_CHROME` environment variable
3. These locations, checked one by one (no configuration needed if your browser is here):
   `/usr/lib/chromium/chromium-headless-shell`, `/usr/bin/chromium-headless-shell`, `/usr/bin/chrome-headless-shell`, `/opt/google/chrome-headless-shell/chrome-headless-shell`, `/usr/lib/chromium/chromium`, `/usr/bin/chromium`, `/usr/bin/chromium-browser`, `/usr/bin/google-chrome`, `/opt/google/chrome/chrome`, `/Applications/Google Chrome.app/Contents/MacOS/Google Chrome`, `/Applications/Chromium.app/Contents/MacOS/Chromium`

---

## 2. Quick start

> You need the extension **and** a Chrome binary: see [Installing Chrome](#installing-chrome).

```php
<?php
use NativePlaywright\Playwright;
use function NativePlaywright\expect;

$browser = Playwright::chromium()->launch();
$page = $browser->newPage();

$page->goto('https://playwright.dev');
expect($page)->toHaveTitle('/Playwright/');

$page->getByRole('link', ['name' => 'Get started'])->click();
expect($page->getByRole('heading', ['name' => 'Installation']))->toBeVisible();

echo $page->title(), PHP_EOL;   // Installation | Playwright
$page->screenshot(['path' => 'installation.png', 'fullPage' => true]);
$browser->close();
```

```bash
php quickstart.php
```

---

## 3. Core concepts

| Object | Role |
|---|---|
| `Playwright` | Entry point: `Playwright::chromium()` returns a `BrowserType` |
| `Browser` | One Chromium process |
| `BrowserContext` | An isolated session (own cookies, storage, cache). Cheap to create because it shares the browser process |
| `Page` | A tab |
| `Frame` | The main frame or an iframe inside a page |
| `Locator` | A way to find elements. Lazy, strict, and auto-waiting |

General conventions:

- **Options** are passed as associative arrays, with the same keys as Playwright: `['timeout' => 5000, 'waitUntil' => 'networkidle']`.
- **Times** are in milliseconds. `timeout => 0` means no limit.
- **URL patterns** come in three forms: a glob (`'**/api/*'`), a PHP regex written as a string (`'/\.png$/'`), or a `Closure(string $url): bool`.

---

## 4. Usage guide

### 4.1 Launching the browser

```php
$browser = Playwright::chromium()->launch([
    'executablePath' => '/usr/lib/chromium/chromium-headless-shell',
    'args'           => ['--lang=en-US'],   // extra Chromium flags
    'timeout'        => 30000,
    'slowMo'         => 0,                  // ms pause after each action (debugging)
    'downloadsPath'  => '/tmp/downloads',
    'proxy'          => ['server' => 'http://proxy:3128', 'bypass' => 'localhost'],
]);

echo $browser->version();          // "156.0.8078.79"
$browser->close();
```

| Option | Default | Description |
|---|---|---|
| `executablePath` | auto-detected | Path to Chromium |
| `args` | `[]` | Extra Chromium flags |
| `ignoreDefaultArgs` | `false` | `true` drops all default flags; or pass an array of flags to drop |
| `headless` | `true` | `false` only has an effect with full Chromium |
| `chromiumSandbox` | `false` | Enable Chromium's sandbox |
| `siteIsolation` | `false` | Enable site isolation (see [Limitations](#9-current-limitations)) |
| `swoole` | auto-detected | Force (or disable) the Swoole transport |
| `channel` | none | `chrome`, `chrome-beta`, `msedge`…: use that installed browser |
| `env` | inherited | Environment variables for the browser (replaces the environment) |
| `handleSIGINT` / `handleSIGTERM` / `handleSIGHUP` | `true` | Close the browser when PHP gets the signal (needs `ext-pcntl`) |
| `tracesDir` | none | Spool trace resources to this directory instead of memory |

A persistent profile (keeps logins between runs):

```php
$context = Playwright::chromium()->launchPersistentContext('/data/profile', ['locale' => 'en-US']);
$page = $context->newPage();
// ...
$context->close();   // also closes the browser
```

### 4.2 Contexts and emulation

```php
$context = $browser->newContext([
    'baseURL'          => 'https://shop.example.com',
    'viewport'         => ['width' => 1366, 'height' => 768],   // null = don't force a size
    'deviceScaleFactor'=> 2,
    'userAgent'        => 'MyBot/1.0',
    'locale'           => 'en-GB',
    'timezoneId'       => 'Europe/London',
    'geolocation'      => ['latitude' => 51.50, 'longitude' => -0.12],
    'permissions'      => ['geolocation', 'notifications'],
    'colorScheme'      => 'dark',
    'extraHTTPHeaders' => ['X-Request-Source' => 'Native Playwright'],
    'httpCredentials'  => ['username' => 'admin', 'password' => 'secret'],
    'ignoreHTTPSErrors'=> true,
    'javaScriptEnabled'=> true,
    'offline'          => false,
    'storageState'     => 'auth.json',   // load saved cookies + localStorage
]);

$page = $context->newPage();
$page->goto('/cart');   // same as https://shop.example.com/cart
```

Device emulation:

```php
$page = $browser->newPage(Playwright::devices('iPhone 13'));
```

Available devices: `iPhone 15`, `iPhone 13`, `iPhone SE`, `iPad Pro 11`, `Pixel 7`, `Galaxy S9+`, `Desktop Chrome`, `Desktop Chrome HiDPI`.

`$browser->newPage($options)` creates a dedicated context for that page. Closing the page also closes the context.

Changing settings while a context is running:

```php
$context->setGeolocation(['latitude' => 48.85, 'longitude' => 2.35]);
$context->setOffline(true);
$context->setExtraHTTPHeaders(['Authorization' => 'Bearer ...']);
$context->grantPermissions(['clipboard-read'], ['origin' => 'https://app.example.com']);
$context->clearPermissions();

$page->setViewportSize(['width' => 800, 'height' => 600]);
$page->emulateMedia(['media' => 'print', 'colorScheme' => 'light']);
```

### 4.3 Navigation

```php
$response = $page->goto('https://example.com', [
    'waitUntil' => 'load',        // load | domcontentloaded | networkidle | commit
    'timeout'   => 15000,
    'referer'   => 'https://google.com',
]);
$response?->status();             // 200

$page->reload();
$page->goBack();
$page->goForward();

$page->waitForLoadState('networkidle');
$page->waitForURL('**/checkout/success');

// Wait for a navigation triggered by an action
$page->expectNavigation(fn() => $page->getByText('Sign in')->click());

$page->url();
$page->title();
$page->content();                 // current HTML
$page->setContent('<h1>Hello</h1>');
```

`goto()` throws `NativePlaywright\Exception` when navigation fails (for example `net::ERR_NAME_NOT_RESOLVED`). It returns `null` for same-document navigations (hash changes).

### 4.4 Finding elements with locators

Prefer locators that reflect how users see the page:

```php
$page->getByRole('button', ['name' => 'Submit']);
$page->getByRole('heading', ['level' => 1]);
$page->getByRole('checkbox', ['checked' => true]);
$page->getByText('Welcome');                    // substring, case-insensitive
$page->getByText('Welcome', ['exact' => true]); // exact match
$page->getByText('/^Total: \d+/');              // regex
$page->getByLabel('Email');
$page->getByPlaceholder('Search');
$page->getByAltText('Logo');
$page->getByTitle('Close');
$page->getByTestId('submit-btn');               // data-testid; rename with Playwright::setTestIdAttribute()
```

CSS / XPath and Playwright's extended syntax:

```php
$page->locator('#cart .item');                  // CSS, pierces shadow DOM
$page->locator('xpath=//table/tr[2]');
$page->locator('//button');                     // detected as XPath
$page->locator('text=Sign out');
$page->locator('li:has-text("Apple")');
$page->locator('button:visible');
$page->locator('.list >> li >> nth=2');         // chaining
```

Filtering, combining and picking by position:

```php
$rows = $page->locator('tr');

$rows->filter(['hasText' => 'Paid']);
$rows->filter(['hasNotText' => 'Cancelled']);
$rows->filter(['has' => $page->getByRole('button', ['name' => 'Edit'])]);
$rows->filter(['visible' => true]);

$rows->first();
$rows->last();
$rows->nth(3);
$rows->count();
foreach ($rows->all() as $row) { /* ... */ }

$page->locator('.card')->getByRole('link');     // search inside
$page->getByRole('button')->and($page->getByTitle('Save'));
$page->getByText('Sign in')->or($page->getByText('Log in'));
```

**Strict mode:** any action on a locator that matches more than one element fails with `strict mode violation`, and the error lists the matches. Narrow it down with `first()`, `nth()` or `filter()`.

### 4.5 Actions

Before every action, Native Playwright waits until the element is **attached, visible, stable (not animating), enabled, and not covered by another element**. Off-screen elements are scrolled into view. You don't need `sleep` calls.

```php
$page->getByRole('button', ['name' => 'Buy']) ->click();
$page->getByText('Photo')                     ->dblclick();
$page->getByLabel('Full name')                ->fill('Jane Doe');
$page->getByLabel('Full name')                ->clear();
$page->getByLabel('OTP code')                 ->pressSequentially('123456', ['delay' => 50]);
$page->getByLabel('Search')                   ->press('Enter');
$page->getByLabel('I agree')                  ->check();
$page->getByLabel('Newsletter')               ->setChecked(false);
$page->getByLabel('Country')                  ->selectOption('Germany');          // by value or label
$page->locator('select[multiple]')            ->selectOption(['a', 'b']);
$page->locator('select')                      ->selectOption(['index' => 2]);
$page->locator('.menu')                       ->hover();
$page->locator('#item')                       ->dragTo($page->locator('#trash'));
$page->locator('input')                       ->focus();
$page->locator('.box')                        ->dispatchEvent('click');
$page->locator('button')                      ->tap();                             // requires hasTouch
```

Options for mouse actions:

```php
$locator->click([
    'button'     => 'right',              // left | right | middle
    'clickCount' => 2,
    'delay'      => 100,                   // ms between press and release
    'position'   => ['x' => 5, 'y' => 5],  // relative to the element's top-left corner
    'modifiers'  => ['Shift', 'ControlOrMeta'],
    'force'      => true,                  // skip actionability checks
    'trial'      => true,                  // run the checks only, don't click
    'timeout'    => 5000,
]);
```

Like Playwright, `Page` also has selector shortcuts: `$page->click('#ok')`, `$page->fill('#q', 'x')`, `$page->check(...)`…

### 4.6 Reading data and waiting

```php
$el = $page->locator('#total');

$el->textContent();       // ?string
$el->innerText();
$el->innerHTML();
$el->getAttribute('href');
$el->inputValue();        // input / textarea / select
$el->boundingBox();       // ['x','y','width','height'] or null

$el->isVisible();         // does not wait
$el->isHidden();
$el->isEnabled();
$el->isChecked();
$el->isEditable();

$page->locator('li')->allTextContents();   // string[]
$page->locator('li')->allInnerTexts();

$page->locator('main')->ariaSnapshot();    // accessibility tree as YAML
```

Waiting for a specific state:

```php
$page->locator('.spinner')->waitFor(['state' => 'hidden']);    // attached | detached | visible | hidden
$page->locator('.result')->waitFor(['timeout' => 10000]);
$page->waitForSelector('#toast', ['state' => 'visible']);
$page->waitForFunction('() => window.appReady === true');
$page->waitForTimeout(500);     // for debugging only
```

### 4.7 Running JavaScript

```php
$page->evaluate('document.title');                                    // expression
$page->evaluate('(a) => a.x + a.y', ['x' => 1, 'y' => 2]);           // function with an argument
$page->evaluate('async () => (await fetch("/api/me")).json()');      // promises are awaited

$page->locator('#price')->evaluate('el => el.dataset.value');
$page->locator('li')->evaluateAll('(els, sep) => els.map(e => e.textContent).join(sep)', ', ');

$page->addInitScript('Object.defineProperty(navigator, "webdriver", { get: () => false })');
$page->addScriptTag(['url' => 'https://cdn.example.com/lib.js']);
$page->addStyleTag(['content' => '* { animation: none !important }']);
```

Return values are converted to PHP types: objects become associative arrays, `Date` becomes an ISO string, and `NaN`/`Infinity` become floats. Values that can't be serialized (DOM nodes, `window`, functions) become `null`.

### 4.8 Keyboard, mouse, touch

```php
$page->keyboard->type('Hello world', ['delay' => 30]);
$page->keyboard->press('ControlOrMeta+A');     // Control on Linux/Windows, Meta on macOS
$page->keyboard->press('Shift+Tab');
$page->keyboard->down('Shift');
$page->keyboard->up('Shift');
$page->keyboard->insertText('😀');

$page->mouse->move(100, 200, ['steps' => 10]);
$page->mouse->down();
$page->mouse->up();
$page->mouse->click(300, 400, ['button' => 'right']);
$page->mouse->wheel(0, 500);

$page->touchscreen->tap(50, 50);
```

### 4.9 Iframes

```php
$frame = $page->frameLocator('iframe#payment');
$frame->getByLabel('Card number')->fill('4111 1111 1111 1111');
$frame->getByRole('button', ['name' => 'Pay'])->click();

// Nested iframes
$page->frameLocator('#outer')->frameLocator('#inner')->locator('button')->click();

// Direct access to Frame objects
$page->frame('payment');                         // by name attribute
$page->frame(['url' => '**/checkout/*']);
$page->frames();
$page->mainFrame()->childFrames();
```

Same-origin and cross-origin iframes are both supported with the default configuration.

### 4.10 Network: monitoring and interception

Monitoring:

```php
$page->on('request',  fn(NativePlaywright\Request $r)  => print("> {$r->method()} {$r->url()}\n"));
$page->on('response', fn(NativePlaywright\Response $r) => print("< {$r->status()} {$r->url()}\n"));
$page->on('requestfailed', fn($r) => print("x {$r->url()} {$r->failure()['errorText']}\n"));

$response = $page->expectResponse('**/api/orders*', fn() => $page->getByText('Load orders')->click());
$data = $response->json();
$response->request()->postDataJSON();
```

Intercepting and modifying requests (routes):

```php
use NativePlaywright\Route;
use NativePlaywright\Request;

// Mock a response
$page->route('**/api/user', fn(Route $route) => $route->fulfill([
    'status' => 200,
    'json'   => ['id' => 1, 'name' => 'Test'],
]));

// Block heavy resources
$page->route('/\.(png|jpe?g|gif|webp|woff2?)$/', fn(Route $route) => $route->abort());

// Modify a request before it is sent
$page->route('**/api/**', fn(Route $route, Request $req) => $route->continue([
    'headers' => array_merge($req->headers(), ['authorization' => 'Bearer xyz']),
]));

// Hand over to a handler registered earlier
$page->route('**/*', fn(Route $route) => $route->fallback());

// Apply only N times
$page->route('**/flaky', fn(Route $r) => $r->abort('timedout'), ['times' => 1]);

// Apply to every page in a context
$context->route('**/analytics/**', fn(Route $r) => $r->abort());

$page->unroute('**/api/user');
$page->unrouteAll();
```

Handlers registered later take precedence. Page handlers run before context handlers. If no handler resolves a request, it continues to the network.

### 4.11 Events

```php
$page->on('console',   fn(NativePlaywright\ConsoleMessage $m) => print("[{$m->type()}] {$m->text()}\n"));
$page->on('pageerror', fn(NativePlaywright\JSError $e) => print("JS error: {$e->message()}\n"));
$page->on('close',     fn() => print("page closed\n"));
$page->once('load',    fn() => print("loaded\n"));
$page->off('console');
```

Waiting for an event caused by an action. The listener is registered **before** the action runs, so the event is never missed:

```php
$msg = $page->expectConsoleMessage(fn() => $page->getByText('Log')->click());
$req = $page->expectRequest('**/track', fn() => $page->getByText('Buy')->click());
$err = $page->expectEvent('pageerror', fn() => $page->getByText('Break')->click());

// Wait for an event that matches a predicate
$page->waitForEvent('console', fn($m) => str_contains($m->text(), 'ready'), 10000);
```

| Object | Events |
|---|---|
| Page | `console`, `pageerror`, `dialog`, `popup`, `download`, `filechooser`, `request`, `response`, `requestfinished`, `requestfailed`, `load`, `domcontentloaded`, `frameattached`, `framenavigated`, `framedetached`, `close`, `crash` |
| BrowserContext | `page`, `close`, `request`, `response`, `requestfinished`, `requestfailed`, `console`, `dialog`, `weberror` |
| Browser | `disconnected` |

### 4.12 Dialogs, popups, downloads, uploads

**Dialogs** (`alert` / `confirm` / `prompt` / `beforeunload`): if there is no handler, the dialog is dismissed automatically, as in Playwright.

```php
$page->on('dialog', fn(NativePlaywright\Dialog $d) => $d->accept('prompt value'));
$dialog = $page->expectDialog(fn() => $page->getByText('Delete')->click());   // handle the dialog yourself
```

**Popups and new tabs:**

```php
$popup = $page->expectPopup(fn() => $page->getByText('Open in new tab')->click());
$popup->waitForLoadState();
echo $popup->title();

$newPage = $context->expectPage(fn() => $page->evaluate('() => window.open("/help")'));
```

**Downloads:**

```php
$download = $page->expectDownload(fn() => $page->getByText('Export CSV')->click());
$download->suggestedFilename();      // "report.csv"
$download->saveAs('/data/report.csv');
$download->path();                   // temporary file; waits for completion
```

**Uploads:**

```php
$page->getByLabel('Avatar')->setInputFiles('/path/avatar.png');
$page->locator('input[type=file]')->setInputFiles(['/a.pdf', '/b.pdf']);
$page->locator('input[type=file]')->setInputFiles([
    'name' => 'data.csv', 'mimeType' => 'text/csv', 'buffer' => "a,b\n1,2",
]);

// Through the native file chooser
$chooser = $page->expectFileChooser(fn() => $page->getByText('Upload')->click());
$chooser->setFiles('/path/file.txt');
```

### 4.13 Screenshots and PDF

```php
$png = $page->screenshot();                                   // returns bytes
$page->screenshot(['path' => 'full.png', 'fullPage' => true]);
$page->screenshot(['path' => 'shot.jpg', 'type' => 'jpeg', 'quality' => 80]);
$page->screenshot(['clip' => ['x' => 0, 'y' => 0, 'width' => 400, 'height' => 300]]);
$page->screenshot(['omitBackground' => true]);                // transparent background
$page->locator('.chart')->screenshot(['path' => 'chart.png']);

$page->pdf([
    'path'            => 'invoice.pdf',
    'format'          => 'A4',          // Letter, Legal, A0–A6, ...
    'landscape'       => false,
    'printBackground' => true,
    'margin'          => ['top' => '1cm', 'bottom' => '1cm', 'left' => '15mm', 'right' => '15mm'],
    'displayHeaderFooter' => true,
    'footerTemplate'  => '<div style="font-size:8px;width:100%;text-align:center"><span class="pageNumber"></span></div>',
]);
```

### 4.14 Cookies and storage state

```php
$context->cookies();                                      // all cookies
$context->cookies('https://example.com');                 // cookies for a URL
$context->addCookies([
    ['name' => 'session', 'value' => 'abc', 'url' => 'https://example.com'],
    ['name' => 'lang', 'value' => 'en', 'domain' => '.example.com', 'path' => '/', 'httpOnly' => true],
]);
$context->clearCookies(['name' => 'session']);
$context->clearCookies();
```

Log in once and reuse the session:

```php
// First run: log in and save the state
$page->goto('/login');
$page->getByLabel('Email')->fill('me@example.com');
$page->getByLabel('Password')->fill('...');
$page->getByRole('button', ['name' => 'Sign in'])->click();
$page->waitForURL('**/dashboard');
$context->storageState(['path' => 'auth.json']);

// Later runs
$context = $browser->newContext(['storageState' => 'auth.json']);
```

### 4.15 Calling PHP from the page

```php
$page->exposeFunction('sha256', fn(string $s) => hash('sha256', $s));
$page->evaluate('async () => await window.sha256("hello")');

$context->exposeBinding('whoAmI', fn(array $source) => $source['page']->url());
```

Functions are installed before the page's own scripts run, and they survive navigations.

### 4.16 Timeouts and errors

```php
$context->setDefaultTimeout(10000);              // every action in the context
$context->setDefaultNavigationTimeout(20000);
$page->setDefaultTimeout(5000);                  // override at page level
$locator->click(['timeout' => 2000]);            // override for one call
```

```php
use NativePlaywright\Exception;
use NativePlaywright\TimeoutError;

try {
    $page->getByText('Does not exist')->click(['timeout' => 1000]);
} catch (TimeoutError $e) {
    // "locator.click: Timeout 1000ms exceeded.
    //  Call log:
    //    - waiting for internal:text="Does not exist"i"
} catch (Exception $e) {
    // navigation errors, strict mode violations, closed pages, ...
}
```

`TimeoutError` extends `NativePlaywright\Exception`, which extends `\RuntimeException`.

### 4.17 Raw CDP access

Use this for Chrome features the API doesn't cover:

```php
$cdp = $page->newCDPSession();
$cdp->send('Performance.enable');
$metrics = $cdp->send('Performance.getMetrics');
$cdp->on('Network.webSocketFrameReceived', fn(array $p) => print($p['response']['payloadData']));

$browserCdp = $browser->newBrowserCDPSession();
```

### 4.18 Assertions with `expect()`

`expect()` works like Playwright Test's: web-first assertions retry until they pass or time out (default 5 s), so you never sleep before checking.

```php
use function NativePlaywright\expect;

expect($page->getByRole('heading'))->toHaveText('Welcome');
expect($page->locator('.item'))->toHaveCount(3);
expect($page->getByLabel('Email'))->toHaveValue('/@example\.com$/');   // "/regex/flags" strings are regexes
expect($page->locator('#save'))->not()->toBeDisabled();
expect($page)->toHaveURL('/dashboard');                                 // relative to baseURL
expect($page)->toHaveTitle('/Orders/');
expect($page->locator('nav'))->toMatchAriaSnapshot(<<<'YAML'
    - list:
      - listitem: Home
      - listitem: /Orders.*/
    YAML);
expect($page)->toHaveScreenshot('home.png', ['maxDiffPixelRatio' => 0.01]);   // needs ext-gd
```

| Subject | Matchers |
|---|---|
| `Locator` | `toBeAttached`, `toBeVisible`, `toBeHidden`, `toBeEnabled`, `toBeDisabled`, `toBeChecked`, `toBeEditable`, `toBeEmpty`, `toBeFocused`, `toBeInViewport`, `toHaveText`, `toContainText`, `toHaveValue`, `toHaveValues`, `toHaveAttribute`, `toHaveClass`, `toContainClass`, `toHaveCSS`, `toHaveId`, `toHaveCount`, `toHaveJSProperty`, `toHaveRole`, `toHaveAccessibleName`, `toHaveAccessibleDescription`, `toHaveAccessibleErrorMessage`, `toMatchAriaSnapshot`, `toHaveScreenshot` |
| `Page` | `toHaveTitle`, `toHaveURL`, `toHaveScreenshot` |
| `APIResponse` | `toBeOK` |
| any value | `toBe`, `toEqual`, `toStrictEqual`, `toBeTruthy`, `toBeFalsy`, `toBeNull`, `toBeDefined`, `toBeUndefined`, `toBeNaN`, `toBeInstanceOf`, `toBeGreaterThan(OrEqual)`, `toBeLessThan(OrEqual)`, `toBeCloseTo`, `toContain`, `toContainEqual`, `toHaveLength`, `toHaveProperty`, `toMatch`, `toMatchObject`, `toThrow` |

```php
use NativePlaywright\Expect;

Expect::configure(['timeout' => 10_000]);                    // default for every assertion
expect($locator)->toBeVisible(['timeout' => 500]);           // per call
Expect::soft($locator)->toHaveText('A');                     // collect instead of throwing…
$errors = Expect::softErrors();                              // …and read them later
Expect::poll(fn() => $api->get('/status')->json()['state'])->toBe('ready');   // retry any closure
```

A failed assertion throws `NativePlaywright\ExpectError` with the expected and received values, so it works with PHPUnit, Pest or plain scripts. Screenshot baselines are written on the first run (or with `['update' => true]`).

### 4.19 API testing (`APIRequestContext`)

Send HTTP requests without a page, with cookies kept in a jar, or share cookies with a browser context:

```php
$api = Playwright::request()->newContext([
    'baseURL' => 'https://api.example.com',
    'extraHTTPHeaders' => ['Authorization' => 'Bearer ' . $token],
]);
$res = $api->post('/orders', ['data' => ['sku' => 'A1', 'qty' => 2]]);   // arrays are sent as JSON
expect($res)->toBeOK();
$order = $res->json();

$api->get('/search', ['params' => ['q' => 'shoes']]);
$api->post('/login', ['form' => ['user' => 'a', 'pass' => 'b']]);
$api->post('/upload', ['multipart' => ['file' => ['name' => 'a.txt', 'mimeType' => 'text/plain', 'buffer' => 'hello']]]);
$api->dispose();

$context->request()->get('/api/me');   // uses and updates the context's cookies
```

Under Swoole the requests run on Swoole's HTTP client, so they suspend only the calling coroutine.

### 4.20 Tracing (Playwright Trace Viewer)

Traces are compatible with Playwright's own Trace Viewer: actions, DOM snapshots before and after each action, screenshots, network and console.

```php
$context->tracing()->start(['screenshots' => true, 'snapshots' => true]);
// ... test steps ...
$context->tracing()->stop(['path' => 'trace.zip']);
```

Open it with `npx playwright show-trace trace.zip` or by dropping the file on [trace.playwright.dev](https://trace.playwright.dev). Use `startChunk()` / `stopChunk(['path' => ...])` to write one file per test without restarting, and `group('Login')` / `groupEnd()` to nest steps. Writing the zip needs `ext-zip`. Long traces can be spooled to disk with the launch option `tracesDir`.

### 4.21 Video recording

```php
$context = $browser->newContext(['recordVideo' => ['dir' => 'videos/', 'size' => ['width' => 800, 'height' => 450]]]);
$page = $context->newPage();
// ...
$page->close();                               // the video is complete once the page is closed
$page->video()->saveAs('videos/checkout.webm');
```

Videos are WebM (VP8), like Playwright's. Encoding needs **ffmpeg** (`apt-get install ffmpeg`, `brew install ffmpeg`), or set `NATIVE_PLAYWRIGHT_FFMPEG=/path/to/ffmpeg`. Without a working ffmpeg, `newContext()` throws with that hint.

### 4.22 HAR: record and replay

```php
// record every request of a context into a HAR (written on close)
$context = $browser->newContext(['recordHar' => ['path' => 'shop.har', 'urlFilter' => '**/api/**']]);
// ... later, replay it offline:
$context->routeFromHAR('shop.har', ['url' => '**/api/**', 'notFound' => 'fallback']);
// or refresh the HAR from the real server:
$context->routeFromHAR('shop.har', ['update' => true]);
```

A `.zip` path stores bodies as separate files, like Playwright. `recordHar` also accepts `content` (`embed`, `attach`, `omit`) and `mode` (`full`, `minimal`). `$page->routeFromHAR()` works per page.

### 4.23 Fake time (`clock`)

```php
$page->clock()->install(['time' => '2025-01-01 09:00:00']);
$page->goto('/countdown');
$page->clock()->fastForward('05:00');           // 5 minutes, firing due timers once
$page->clock()->runFor(2000);                   // 2 s, every timer in order
$page->clock()->pauseAt('2025-01-01 10:00:00');
$page->clock()->setFixedTime('2025-02-14');     // Date.now() frozen, timers still run
```

Durations are milliseconds or `"mm:ss"` / `"hh:mm:ss"`; times are `DateTimeInterface`, date strings or epoch milliseconds.

### 4.24 WebSockets

Observe WebSockets opened by the page:

```php
$page->on('websocket', function (NativePlaywright\WebSocket $ws) {
    $ws->on('framesent', fn(array $f) => print("> {$f['payload']}\n"));
    $ws->on('framereceived', fn(array $f) => print("< {$f['payload']}\n"));
});
```

Mock or intercept them with `routeWebSocket()`:

```php
$page->routeWebSocket('wss://example.com/live', function (NativePlaywright\WebSocketRoute $ws) {
    $ws->onMessage(fn(string $m) => $ws->send($m === 'ping' ? 'pong' : "echo: $m"));   // no server at all
});

$page->routeWebSocket('/live', function (NativePlaywright\WebSocketRoute $ws) {
    $server = $ws->connectToServer();                       // proxy to the real server…
    $ws->onMessage(fn(string $m) => $server->send(strtoupper($m)));   // …rewriting messages
});
```

### 4.25 Workers and service workers

```php
$worker = $page->expectEvent('worker', fn() => $page->click('#start'));
echo $worker->url(), ' ', $worker->evaluate('() => self.name');

$sw = $context->expectEvent('serviceworker', fn() => $page->goto('/pwa'));
$context->serviceWorkers();          // already running ones
```

Requests made by a service worker appear on the context (`$context->on('request', …)`) with `$request->serviceWorker()` set. Set `'serviceWorkers' => 'block'` in the context options to disable them.

### 4.26 Overlays: locator handlers

Dismiss a cookie banner or a newsletter popup whenever it gets in the way of an action:

```php
$page->addLocatorHandler($page->getByRole('dialog', ['name' => 'Cookies']), function () use ($page) {
    $page->getByRole('button', ['name' => 'Accept'])->click();
});
```

Options: `times` (run at most N times), `noWaitAfter` (don't wait for the overlay to disappear). Remove it with `removeLocatorHandler()`.

### 4.27 Coverage, accessibility, performance

```php
$page->coverage()->startJSCoverage();
$page->goto('/');
$entries = $page->coverage()->stopJSCoverage();   // [['url', 'source', 'functions' => [...]], ...] (V8 format)

$tree = $page->accessibility()->snapshot();       // ['role' => 'WebArea', 'name' => ..., 'children' => [...]]
echo $page->locator('main')->ariaSnapshot();      // YAML, the format toMatchAriaSnapshot() takes

$browser->startTracing($page, ['path' => 'perf.json', 'screenshots' => true]);   // Chrome performance trace
$page->goto('/');
$browser->stopTracing();                          // open perf.json in Chrome DevTools > Performance
```

### 4.28 Attaching to a running Chrome (`connectOverCDP`)

```php
// chrome --remote-debugging-port=9222
$browser = Playwright::chromium()->connectOverCDP('http://127.0.0.1:9222');
$context = $browser->contexts()[0];        // the existing profile, with its open tabs
$page = $context->pages()[0] ?? $context->newPage();
$browser->close();                         // disconnects; Chrome keeps running
```

Also accepts the `ws://…/devtools/browser/…` endpoint and `wss://` (remote browser services), with `headers` for authentication. `BrowserType::connect()` (Playwright's own server protocol) is not supported because it needs Node.

---

## 5. Using with Swoole

Native Playwright detects when `launch()` is called inside a coroutine. In that case the transport uses Swoole's own reactor:

- Each call suspends only the calling coroutine and **never blocks the worker**.
- Many coroutines share one browser and run concurrently on different pages or contexts.
- Event handlers (`route`, `dialog`, `console`…) run in their own coroutines.

```php
use NativePlaywright\Playwright;
use function Swoole\Coroutine\run;

run(function () {
    $browser = Playwright::chromium()->launch();
    $wg = new Swoole\Coroutine\WaitGroup();

    foreach (['https://a.com', 'https://b.com', 'https://c.com'] as $url) {
        $wg->add();
        go(function () use ($browser, $url, $wg) {
            try {
                $page = $browser->newPage();          // a dedicated context per task
                $page->goto($url);
                echo $url, ': ', $page->title(), PHP_EOL;
                $page->close();
            } finally {
                $wg->done();
            }
        });
    }

    $wg->wait();
    $browser->close();
});
```

### In a Swoole HTTP server

See the full example in [examples/swoole-server.php](examples/swoole-server.php).

```php
$server->on('workerStart', function () use (&$browser) {
    $browser = Playwright::chromium()->launch();      // one browser per worker
});

$server->on('request', function ($req, $res) use (&$browser) {
    $context = $browser->newContext();                // isolation per request
    try {
        $page = $context->newPage();
        $page->goto($req->get['url']);
        $res->header('Content-Type', 'image/png');
        $res->end($page->screenshot());
    } finally {
        $context->close();
    }
});
```

Everything that waits suspends only the current coroutine: auto-waiting actions, `expect()` retries, `Expect::poll()`, `waitForTimeout()`, `APIRequestContext` requests (Swoole HTTP client) and `connectOverCDP()`.

**Rules:**

1. **Launch in `workerStart`**, never before the fork. Each process needs its own browser.
2. **Use one context per request** and close it in `finally`. A context is far cheaper than a new browser.
3. Don't share a `Browser` between processes.
4. To force a transport, use `launch(['swoole' => true|false])`.

---

## 6. Migrating from Playwright (JS)

| Playwright (JS) | Native Playwright (PHP) |
|---|---|
| `const browser = await chromium.launch()` | `$browser = Playwright::chromium()->launch()` |
| `await page.goto(url, { waitUntil: 'networkidle' })` | `$page->goto($url, ['waitUntil' => 'networkidle'])` |
| `page.getByRole('button', { name: 'OK' })` | `$page->getByRole('button', ['name' => 'OK'])` |
| `await locator.click()` | `$locator->click()` |
| `page.keyboard.press('Enter')` | `$page->keyboard->press('Enter')` |
| `page.on('console', m => ...)` | `$page->on('console', fn($m) => ...)` |
| `const [popup] = await Promise.all([page.waitForEvent('popup'), click()])` | `$popup = $page->expectPopup(fn() => ...)` |
| `const resp = await page.waitForResponse('**/api')` (with an action) | `$resp = $page->expectResponse('**/api', fn() => ...)` |
| `await route.fulfill({ json })` | `$route->fulfill(['json' => ...])` |
| `await page.$eval(sel, fn)` | `$page->evalOnSelector($sel, $fn)` |
| `await page.$$eval(sel, fn)` | `$page->evalOnSelectorAll($sel, $fn)` |
| `devices['iPhone 13']` | `Playwright::devices('iPhone 13')` |
| Regex `/abc/i` | String `'/abc/i'` |
| `await expect(locator).toHaveText('x')` | `expect($locator)->toHaveText('x')` |
| `expect(x).not.toBe(y)` | `expect($x)->not()->toBe($y)` |
| `const api = await request.newContext()` | `$api = Playwright::request()->newContext()` |

Every call is synchronous; there is no `await`. Under Swoole, waiting only suspends the current coroutine.

---

## 7. Performance

Measured on x86_64 Linux (GitHub Codespace, 2 vCPU, PHP 8.4, chrome-headless-shell 158) against Playwright 1.65 for Node, same Chromium binary. The full feature-by-feature table (61 scenarios: navigation, locators, every action, assertions, network, screenshots, tracing, HAR, clock…) is in [bench/RESULTS.md](bench/RESULTS.md); Native Playwright is faster or equal in 54 of them.

| Metric | Native Playwright 1.0 | Playwright (Node) |
|---|---|---|
| Driver process | none | 1 Node process |
| Driver PSS | **~21 MB** (whole PHP process) | ~116–122 MB |
| Chromium PSS, 5 pages / 5 contexts | **~206 MB** | ~220 MB |
| **Total RAM** | **~227 MB** | ~338 MB |
| `evaluate('1+1')` | **0.27 ms** | 0.61 ms |
| Locator reads (`textContent`, `count`, `isVisible`…) | **~0.30 ms** | ~0.85 ms |
| `expect(...)->toHaveText()` (passing) | **0.35 ms** | 1.13 ms |
| `fill` / `press` / `selectOption` | **1.4 / 1.2 / 0.7 ms** | 3.8 / 3.8 / 3.2 ms |
| `click`, `check`, `hover` | 33 / 33 / 50 ms (frame-bound, same as Node) | 33 / 33 / 50 ms |
| `goto` (local page) | **10.3 ms** | 13.2 ms |
| `APIRequestContext.get` | **0.23 ms** | 0.98 ms |
| PNG screenshot (viewport) | 50 ms | **33 ms** |

Where Native Playwright is slower: PNG screenshots (one extra frame), `evalOnSelectorAll` (elements cross from the isolated world to the page in extra round trips: 2.5 vs 1.4 ms) and `recordHar` context teardown.

**Why it is lighter:**

- No intermediate Node process; data is serialized once.
- A pipe instead of a WebSocket: no port, no handshake, no frame masking.
- `chrome-headless-shell` is preferred. Full Chromium used ~856 MB for 5 pages; headless-shell used ~257 MB.
- Memory-saving default flags: `--in-process-gpu`, `--no-startup-window`, site isolation off, background services disabled; Chrome's zygote is kept so renderers share memory.
- Page setup is pipelined (about 10 commands in one round trip). A click is also a single round trip.
- Events with no listener are dropped immediately, and finished requests are released.

---

## 8. Architecture

```
┌──────────────────── PHP process ────────────────────┐        ┌──────── Chromium ────────┐
│  your code                                          │        │                          │
│     │                                               │  pipe  │  browser ── renderer(s)  │
│  native_playwright.so                               │ fd 3/4 │                          │
│   ├─ Playwright API (PHP, embedded, autoloaded)     │◄──────►│  CDP                     │
│   ├─ Transport (blocking | Swoole)                  │ JSON\0 │                          │
│   └─ pipe.c (spawn, poll, frame splitting)          │        │  isolated world:         │
└─────────────────────────────────────────────────────┘        │  selector engine         │
                                                               └──────────────────────────┘
```

| Component | Role |
|---|---|
| [ext/pipe.c](ext/pipe.c) | C: `posix_spawn` Chromium, non-blocking pipe fds 3/4, `poll`, split frames on `\0` (class `NativePlaywright\Native\Pipe`) |
| [ext/native_playwright.c](ext/native_playwright.c) | Module, ini settings, and the autoloader that compiles the embedded PHP classes on first use |
| [ext/library.h](ext/library.h) | The PHP sources of `src/NativePlaywright/`, embedded as strings (generated by `make library`) |
| [src/NativePlaywright/Transport.php](src/NativePlaywright/Transport.php) | Matches responses to requests and dispatches events. Reentrant: a handler can issue new commands while another command is waiting |
| [src/NativePlaywright/BlockingTransport.php](src/NativePlaywright/BlockingTransport.php) | CLI/FPM: waits with `poll()` in the native Pipe |
| [src/NativePlaywright/SwooleTransport.php](src/NativePlaywright/SwooleTransport.php) | One reader coroutine parks on the fd (`System::waitEvent`); calling coroutines park on a `Channel` |
| [src/NativePlaywright/Injected.php](src/NativePlaywright/Injected.php) | Selector engine (CSS, text, XPath, ARIA role, label…) and actionability checks. Runs in an isolated world, invisible to the page |
| Browser / Page / Locator… | Public API |

- **Auto-attach** with `waitForDebuggerOnStart`: emulation, init scripts, routes and bindings are applied before the page runs its first line of JavaScript.
- Only the classes you use are compiled (once per request under PHP-FPM, once per process under CLI and Swoole).
- The C part uses the standard Zend API only, which is why one source tree builds on PHP 8.1 – 8.6, NTS and ZTS.

---

## 9. Current limitations

Native Playwright aims at the full Playwright library API for Chromium. Not included:

| Not included | Why / alternative |
|---|---|
| Firefox, WebKit | They need Playwright's patched browser builds and protocols; Chromium only (Chrome, Edge and other Chromium browsers work through `channel` / `executablePath`) |
| `BrowserType::connect()` to a Playwright server | That protocol is served by Node; use `connectOverCDP()` |
| Electron, Android | Out of scope |
| Playwright Test runner, codegen, UI mode, Inspector (`page.pause()` is a no-op) | Use PHPUnit or Pest with `expect()`; open traces in the Trace Viewer |
| Component testing | Out of scope |

Note: Native Playwright **disables site isolation by default** to save RAM. Cross-origin iframes still work. If you browse untrusted content, turn it back on with `'siteIsolation' => true`.

---

## 10. Troubleshooting

| Symptom | Cause and fix |
|---|---|
| `Chromium not found` | Install Chrome and give its path: see [Installing Chrome](#installing-chrome) |
| `Class "NativePlaywright\\Playwright" not found` | Make sure the extension is loaded (`php --ri native_playwright`) and `native_playwright.enable_library` is on |
| The extension fails to load with an API version mismatch | Reinstall with PIE/PECL for the PHP binary you run (`pie install` uses the `php` on your PATH) |
| Chromium exits immediately when running as root | Keep `chromiumSandbox => false` (the default) |
| `strict mode violation` | The locator matches several elements; narrow it with `first()`, `nth()` or `filter()` |
| `Timeout ... exceeded` with `element is not visible / not enabled / intercepts pointer events` | The last line of the call log shows which condition wasn't met |
| High RAM usage | Use `chrome-headless-shell`, close contexts when done, and don't launch a new browser per task |
| Hangs in a Swoole server | Don't launch before the fork; always launch in `workerStart` |
| Segmentation fault at exit when using Swoole | Xdebug is loaded. Swoole is incompatible with Xdebug (it crashes even without Native Playwright); run Swoole processes with `-d xdebug.mode=off`, or don't load Xdebug at all |

---

## 11. Development

```bash
make library           # embed src/NativePlaywright/*.php into ext/library.h, regenerate stubs/
make test TAG=8.1-zts  # build ext/ with phpize and run the e2e suite in an official php Docker image
make matrix            # the same on PHP 8.1 – 8.6, NTS and ZTS
make package           # regenerate ext/package.xml (PECL)
make shell TAG=8.4-cli # shell inside a test image
```

While working on the PHP side you don't need to rebuild the extension: point it at the sources.

```bash
php -d native_playwright.library_path=$PWD/src/NativePlaywright your-script.php
```

Layout:

```
ext/                     the extension (phpize tree, PECL/PIE build-path)
  native_playwright.c    module, ini, autoloader for the embedded library
  pipe.c                 browser process + CDP pipe
  library.h              generated: embedded copy of src/NativePlaywright (make library)
src/NativePlaywright/    the Playwright API, written in PHP
stubs/                   generated IDE / static-analysis stubs (make library)
docs/API.md              generated API reference (php tools/gen-api-docs.php)
tests/e2e.php            end-to-end suite (77 scenarios, run blocking and in Swoole coroutines)
tests/trace-viewer.sh    opens a recorded trace in Playwright's own Trace Viewer
tests/swoole-server.sh   concurrent requests against examples/swoole-server.php
tests/www/               HTML/PHP fixtures used by the tests
tools/                   gen-library.php, gen-stubs.php, gen-api-docs.php, package-xml.php, test-matrix.sh
Dockerfile.test          test image: official php image + chrome-headless-shell + ffmpeg + Swoole
bench/                   benchmarks vs Playwright (Node): suite.php/.mjs + run-suite.sh, RESULTS.md
examples/                basic example and a Swoole HTTP server
```

Contribution guidelines:

- Write new logic in PHP under `src/NativePlaywright/` (PHP 8.1 syntax). Only add C when a syscall is needed.
- Run `make library` and `php tools/gen-api-docs.php`, and commit `ext/library.h`, `stubs/` and `docs/API.md` together with changes to `src/` (CI checks that they match).
- Mark public methods that exist only for other classes with `@internal`; they are hidden from the API reference.
- Every new feature needs a scenario in `tests/e2e.php` that passes in both modes (blocking and Swoole).

### Releasing

1. Bump `PHP_NATIVE_PLAYWRIGHT_VERSION` in `ext/php_native_playwright.h`, then run `make package`.
2. Commit, then tag: `git tag v1.0.2 && git push --tags`.
3. The release workflow builds `native_playwright-<version>.tgz` (PECL) and attaches it to the GitHub release. Packagist picks up the tag for PIE.

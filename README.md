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

The full usage guide lives in **[docs/guide.md](docs/guide.md)**, one section per feature:

- [Launching the browser](docs/guide.md#1-launching-the-browser)
- [Contexts and emulation](docs/guide.md#2-contexts-and-emulation)
- [Navigation](docs/guide.md#3-navigation)
- [Finding elements with locators](docs/guide.md#4-finding-elements-with-locators)
- [Actions](docs/guide.md#5-actions)
- [Reading data and waiting](docs/guide.md#6-reading-data-and-waiting)
- [Running JavaScript](docs/guide.md#7-running-javascript)
- [Keyboard, mouse, touch](docs/guide.md#8-keyboard-mouse-touch)
- [Iframes](docs/guide.md#9-iframes)
- [Network: monitoring and interception](docs/guide.md#10-network-monitoring-and-interception)
- [Events](docs/guide.md#11-events)
- [Dialogs, popups, downloads, uploads](docs/guide.md#12-dialogs-popups-downloads-uploads)
- [Screenshots and PDF](docs/guide.md#13-screenshots-and-pdf)
- [Cookies and storage state](docs/guide.md#14-cookies-and-storage-state)
- [Calling PHP from the page](docs/guide.md#15-calling-php-from-the-page)
- [Timeouts and errors](docs/guide.md#16-timeouts-and-errors)
- [Raw CDP access](docs/guide.md#17-raw-cdp-access)
- [Assertions with expect()](docs/guide.md#18-assertions-with-expect)
- [API testing (APIRequestContext)](docs/guide.md#19-api-testing-apirequestcontext)
- [Tracing (Playwright Trace Viewer)](docs/guide.md#20-tracing-playwright-trace-viewer)
- [Video recording](docs/guide.md#21-video-recording)
- [HAR: record and replay](docs/guide.md#22-har-record-and-replay)
- [Fake time (clock)](docs/guide.md#23-fake-time-clock)
- [WebSockets](docs/guide.md#24-websockets)
- [Workers and service workers](docs/guide.md#25-workers-and-service-workers)
- [Overlays: locator handlers](docs/guide.md#26-overlays-locator-handlers)
- [Coverage, accessibility, performance](docs/guide.md#27-coverage-accessibility-performance)
- [Attaching to a running Chrome (connectOverCDP)](docs/guide.md#28-attaching-to-a-running-chrome-connectovercdp)

Every public method is listed in the [API reference](docs/API.md).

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

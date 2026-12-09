# Native Playwright: Usage guide

[English](guide.md) | [Tiếng Việt](guide.vi.md)

Back to the [README](../README.md) · Full method list: [API reference](API.md)

## Contents

1. [Launching the browser](#1-launching-the-browser)
2. [Contexts and emulation](#2-contexts-and-emulation)
3. [Navigation](#3-navigation)
4. [Finding elements with locators](#4-finding-elements-with-locators)
5. [Actions](#5-actions)
6. [Reading data and waiting](#6-reading-data-and-waiting)
7. [Running JavaScript](#7-running-javascript)
8. [Keyboard, mouse, touch](#8-keyboard-mouse-touch)
9. [Iframes](#9-iframes)
10. [Network: monitoring and interception](#10-network-monitoring-and-interception)
11. [Events](#11-events)
12. [Dialogs, popups, downloads, uploads](#12-dialogs-popups-downloads-uploads)
13. [Screenshots and PDF](#13-screenshots-and-pdf)
14. [Cookies and storage state](#14-cookies-and-storage-state)
15. [Calling PHP from the page](#15-calling-php-from-the-page)
16. [Timeouts and errors](#16-timeouts-and-errors)
17. [Raw CDP access](#17-raw-cdp-access)
18. [Assertions with expect()](#18-assertions-with-expect)
19. [API testing (APIRequestContext)](#19-api-testing-apirequestcontext)
20. [Tracing (Playwright Trace Viewer)](#20-tracing-playwright-trace-viewer)
21. [Video recording](#21-video-recording)
22. [HAR: record and replay](#22-har-record-and-replay)
23. [Fake time (clock)](#23-fake-time-clock)
24. [WebSockets](#24-websockets)
25. [Workers and service workers](#25-workers-and-service-workers)
26. [Overlays: locator handlers](#26-overlays-locator-handlers)
27. [Coverage, accessibility, performance](#27-coverage-accessibility-performance)
28. [Attaching to a running Chrome (connectOverCDP)](#28-attaching-to-a-running-chrome-connectovercdp)

---

## 1. Launching the browser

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
| `siteIsolation` | `false` | Enable site isolation (see [Limitations](../README.md#9-current-limitations)) |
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

## 2. Contexts and emulation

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

## 3. Navigation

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

## 4. Finding elements with locators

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

## 5. Actions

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

## 6. Reading data and waiting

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

## 7. Running JavaScript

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

## 8. Keyboard, mouse, touch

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

## 9. Iframes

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

## 10. Network: monitoring and interception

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

## 11. Events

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

## 12. Dialogs, popups, downloads, uploads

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

## 13. Screenshots and PDF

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

## 14. Cookies and storage state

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

## 15. Calling PHP from the page

```php
$page->exposeFunction('sha256', fn(string $s) => hash('sha256', $s));
$page->evaluate('async () => await window.sha256("hello")');

$context->exposeBinding('whoAmI', fn(array $source) => $source['page']->url());
```

Functions are installed before the page's own scripts run, and they survive navigations.

## 16. Timeouts and errors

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

## 17. Raw CDP access

Use this for Chrome features the API doesn't cover:

```php
$cdp = $page->newCDPSession();
$cdp->send('Performance.enable');
$metrics = $cdp->send('Performance.getMetrics');
$cdp->on('Network.webSocketFrameReceived', fn(array $p) => print($p['response']['payloadData']));

$browserCdp = $browser->newBrowserCDPSession();
```

## 18. Assertions with `expect()`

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

## 19. API testing (`APIRequestContext`)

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

## 20. Tracing (Playwright Trace Viewer)

Traces are compatible with Playwright's own Trace Viewer: actions, DOM snapshots before and after each action, screenshots, network and console.

```php
$context->tracing()->start(['screenshots' => true, 'snapshots' => true]);
// ... test steps ...
$context->tracing()->stop(['path' => 'trace.zip']);
```

Open it with `npx playwright show-trace trace.zip` or by dropping the file on [trace.playwright.dev](https://trace.playwright.dev). Use `startChunk()` / `stopChunk(['path' => ...])` to write one file per test without restarting, and `group('Login')` / `groupEnd()` to nest steps. Writing the zip needs `ext-zip`. Long traces can be spooled to disk with the launch option `tracesDir`.

## 21. Video recording

```php
$context = $browser->newContext(['recordVideo' => ['dir' => 'videos/', 'size' => ['width' => 800, 'height' => 450]]]);
$page = $context->newPage();
// ...
$page->close();                               // the video is complete once the page is closed
$page->video()->saveAs('videos/checkout.webm');
```

Videos are WebM (VP8), like Playwright's. Encoding needs **ffmpeg** (`apt-get install ffmpeg`, `brew install ffmpeg`), or set `NATIVE_PLAYWRIGHT_FFMPEG=/path/to/ffmpeg`. Without a working ffmpeg, `newContext()` throws with that hint.

## 22. HAR: record and replay

```php
// record every request of a context into a HAR (written on close)
$context = $browser->newContext(['recordHar' => ['path' => 'shop.har', 'urlFilter' => '**/api/**']]);
// ... later, replay it offline:
$context->routeFromHAR('shop.har', ['url' => '**/api/**', 'notFound' => 'fallback']);
// or refresh the HAR from the real server:
$context->routeFromHAR('shop.har', ['update' => true]);
```

A `.zip` path stores bodies as separate files, like Playwright. `recordHar` also accepts `content` (`embed`, `attach`, `omit`) and `mode` (`full`, `minimal`). `$page->routeFromHAR()` works per page.

## 23. Fake time (`clock`)

```php
$page->clock()->install(['time' => '2025-01-01 09:00:00']);
$page->goto('/countdown');
$page->clock()->fastForward('05:00');           // 5 minutes, firing due timers once
$page->clock()->runFor(2000);                   // 2 s, every timer in order
$page->clock()->pauseAt('2025-01-01 10:00:00');
$page->clock()->setFixedTime('2025-02-14');     // Date.now() frozen, timers still run
```

Durations are milliseconds or `"mm:ss"` / `"hh:mm:ss"`; times are `DateTimeInterface`, date strings or epoch milliseconds.

## 24. WebSockets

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

## 25. Workers and service workers

```php
$worker = $page->expectEvent('worker', fn() => $page->click('#start'));
echo $worker->url(), ' ', $worker->evaluate('() => self.name');

$sw = $context->expectEvent('serviceworker', fn() => $page->goto('/pwa'));
$context->serviceWorkers();          // already running ones
```

Requests made by a service worker appear on the context (`$context->on('request', …)`) with `$request->serviceWorker()` set. Set `'serviceWorkers' => 'block'` in the context options to disable them.

## 26. Overlays: locator handlers

Dismiss a cookie banner or a newsletter popup whenever it gets in the way of an action:

```php
$page->addLocatorHandler($page->getByRole('dialog', ['name' => 'Cookies']), function () use ($page) {
    $page->getByRole('button', ['name' => 'Accept'])->click();
});
```

Options: `times` (run at most N times), `noWaitAfter` (don't wait for the overlay to disappear). Remove it with `removeLocatorHandler()`.

## 27. Coverage, accessibility, performance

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

## 28. Attaching to a running Chrome (`connectOverCDP`)

```php
// chrome --remote-debugging-port=9222
$browser = Playwright::chromium()->connectOverCDP('http://127.0.0.1:9222');
$context = $browser->contexts()[0];        // the existing profile, with its open tabs
$page = $context->pages()[0] ?? $context->newPage();
$browser->close();                         // disconnects; Chrome keeps running
```

Also accepts the `ws://…/devtools/browser/…` endpoint and `wss://` (remote browser services), with `headers` for authentication. `BrowserType::connect()` (Playwright's own server protocol) is not supported because it needs Node.

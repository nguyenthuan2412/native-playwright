# API reference

Generated from the extension's stubs by `tools/gen-api-docs.php`; do not edit by hand.
Options are PHP arrays with the same keys as Playwright's JavaScript option objects; durations are milliseconds.
Everything lives in the `NativePlaywright` namespace.

- [`expect()`](#function-expect)
- **Entry points**: [Playwright](#playwright), [BrowserType](#browsertype), [Browser](#browser), [BrowserContext](#browsercontext), [Page](#page), [Frame](#frame)
- **Locating and acting**: [Locator](#locator), [FrameLocator](#framelocator), [ElementHandle](#elementhandle), [JSHandle](#jshandle), [Keyboard](#keyboard), [Mouse](#mouse), [Touchscreen](#touchscreen), [Selectors](#selectors)
- **Assertions**: [Expect](#expect), [LocatorAssertions](#locatorassertions), [PageAssertions](#pageassertions), [APIResponseAssertions](#apiresponseassertions), [GenericAssertions](#genericassertions), [ExpectError](#expecterror)
- **Network**: [Request](#request), [Response](#response), [Route](#route), [WebSocket](#websocket), [WebSocketRoute](#websocketroute), [APIRequest](#apirequest), [APIRequestContext](#apirequestcontext), [APIResponse](#apiresponse)
- **Events and objects**: [ConsoleMessage](#consolemessage), [Dialog](#dialog), [Download](#download), [FileChooser](#filechooser), [JSError](#jserror), [Worker](#worker), [Video](#video), [CDPSession](#cdpsession)
- **Tools**: [Tracing](#tracing), [Clock](#clock), [Coverage](#coverage), [Accessibility](#accessibility)
- **Errors**: [Exception](#exception), [TimeoutError](#timeouterror)

## Function expect()

```php
function expect(mixed $actual, string $message = ''): LocatorAssertions|PageAssertions|APIResponseAssertions|GenericAssertions
```

Returns the matchers for the value: `Locator` → [LocatorAssertions](#locatorassertions), `Page` → [PageAssertions](#pageassertions), `APIResponse` → [APIResponseAssertions](#apiresponseassertions), anything else → [GenericAssertions](#genericassertions). Import it with `use function NativePlaywright\expect;`.

## Playwright

Entry point mirroring Playwright: Playwright::chromium()->launch().

| Method | Description |
|---|---|
| `static chromium(): BrowserType` | Same as [Playwright](https://playwright.dev/docs/api/class-playwright#playwright-chromium) |
| `static request(): APIRequest` | Standalone HTTP client factory: Playwright::request()->newContext(['baseURL' => ...]) ([Playwright](https://playwright.dev/docs/api/class-playwright#playwright-request)) |
| `static selectors(): Selectors` | Same as [Playwright](https://playwright.dev/docs/api/class-playwright#playwright-selectors) |
| `static setTestIdAttribute(string $name): void` | Same as [Playwright](https://playwright.dev/docs/api/class-playwright#playwright-settestidattribute) |
| `static devices(string $name): array` | A few common device descriptors (pass to newContext / newPage). ([Playwright](https://playwright.dev/docs/api/class-playwright#playwright-devices)) |

## BrowserType

| Method | Description |
|---|---|
| `name(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-browsertype#browsertype-name) |
| `executablePath(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-browsertype#browsertype-executablepath) |
| `launch(array $options = []): Browser` | options: executablePath, channel (chrome\|msedge\|...), env (array, replaces the environment), args, ignoreDefaultArgs (bool\|list), headless, timeout (ms), downloadsPath,          proxy (['server','bypass']), chromiumSandbox, slowMo (ms), siteIsolation, swoole (bool, default auto),          handleSIGINT/handleSIGTERM/handleSIGHUP (default true), tracesDir (spool trace resources to disk) ([Playwright](https://playwright.dev/docs/api/class-browsertype#browsertype-launch)) |
| `static channelExecutable(string $channel): string` | Installed browser for a Playwright channel: chrome, chrome-beta, chrome-dev, chrome-canary, msedge, msedge-beta, msedge-dev, chromium ([Playwright](https://playwright.dev/docs/api/class-browsertype#browsertype-channelexecutable)) |
| `connectOverCDP(string $endpointURL, array $options = []): Browser` | Attach to a running Chromium started with --remote-debugging-port (or any CDP endpoint). $endpointURL: http(s)://host:port (resolved via /json/version) or the ws(s):// browser endpoint. options: headers (handshake headers), timeout (ms), slowMo, swoole Existing pages show up in contexts()[0]; close() disconnects and disposes only the contexts created here. ([Playwright](https://playwright.dev/docs/api/class-browsertype#browsertype-connectovercdp)) |
| `static cdpVersion(string $endpointURL, array $headers = [], float $timeout = 30.0): array` | GET <endpoint>/json/version of a Chromium started with --remote-debugging-port. (The DevTools HTTP server keeps connections alive, so read exactly Content-Length bytes.) ([Playwright](https://playwright.dev/docs/api/class-browsertype#browsertype-cdpversion)) |
| `connect(string $wsEndpoint, array $options = []): Browser` | Playwright's own server protocol is not CDP: use connectOverCDP() with a Chromium started with --remote-debugging-port. ([Playwright](https://playwright.dev/docs/api/class-browsertype#browsertype-connect)) |
| `launchPersistentContext(string $userDataDir, array $options = []): BrowserContext` | Launch with a persistent profile; returns its (default) context. Options = launch + context options. ([Playwright](https://playwright.dev/docs/api/class-browsertype#browsertype-launchpersistentcontext)) |

## Browser

| Method | Description |
|---|---|
| `static launch(array $options = []): Browser` | Same as Playwright::chromium()->launch($options). ([Playwright](https://playwright.dev/docs/api/class-browser#browser-launch)) |
| `pid(): int` | Same as [Playwright](https://playwright.dev/docs/api/class-browser#browser-pid) |
| `version(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-browser#browser-version) |
| `browserType(): BrowserType` | Same as [Playwright](https://playwright.dev/docs/api/class-browser#browser-browsertype) |
| `isConnected(): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-browser#browser-isconnected) |
| `contexts(): array` | Same as [Playwright](https://playwright.dev/docs/api/class-browser#browser-contexts) |
| `newContext(array $options = []): BrowserContext` | Same as [Playwright](https://playwright.dev/docs/api/class-browser#browser-newcontext) |
| `newPage(array $options = []): Page` | New page in its own new context (closed together with the page). ([Playwright](https://playwright.dev/docs/api/class-browser#browser-newpage)) |
| `close(): void` | Same as [Playwright](https://playwright.dev/docs/api/class-browser#browser-close) |
| `startTracing(?Page $page = null, array $options = []): void` | Start a Chromium performance trace (open it in Chrome DevTools > Performance). options: path (write the trace there on stop), screenshots (bool), categories (list<string>) ([Playwright](https://playwright.dev/docs/api/class-browser#browser-starttracing)) |
| `stopTracing(): string` | Stop the trace; returns the trace JSON (and writes it to the path given to startTracing()). ([Playwright](https://playwright.dev/docs/api/class-browser#browser-stoptracing)) |
| `newBrowserCDPSession(): CDPSession` | Same as [Playwright](https://playwright.dev/docs/api/class-browser#browser-newbrowsercdpsession) |
| `on(string $event, Closure $handler): void` | Same as [Playwright](https://playwright.dev/docs/api/class-browser#browser-on) |
| `once(string $event, Closure $handler): void` | Same as [Playwright](https://playwright.dev/docs/api/class-browser#browser-once) |
| `off(string $event, ?Closure $handler = null): void` | Same as [Playwright](https://playwright.dev/docs/api/class-browser#browser-off) |
| `removeAllListeners(string $event = ''): void` | Same as [Playwright](https://playwright.dev/docs/api/class-browser#browser-removealllisteners) |
| `listenerCount(string $event): int` | Same as [Playwright](https://playwright.dev/docs/api/class-browser#browser-listenercount) |
| `waitForEvent(string $event, ?Closure $predicate = null, ?float $timeout = null): mixed` | Wait for the next $event (optionally matching $predicate). $timeout in ms; null = default. ([Playwright](https://playwright.dev/docs/api/class-browser#browser-waitforevent)) |
| `expectEvent(string $event, ?Closure $action = null, ?Closure $predicate = null, ?float $timeout = null): mixed` | Start listening, run $action, then wait: no race between trigger and event.   $popup = $page->expectEvent('popup', fn() => $page->click('a[target=_blank]')); ([Playwright](https://playwright.dev/docs/api/class-browser#browser-expectevent)) |

## BrowserContext

| Method | Description |
|---|---|
| `browser(): Browser` | Same as [Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-browser) |
| `setDefaultTimeout(float $ms): void` | Same as [Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-setdefaulttimeout) |
| `setDefaultNavigationTimeout(float $ms): void` | Same as [Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-setdefaultnavigationtimeout) |
| `tracing(): Tracing` | Record a trace for Playwright's Trace Viewer. ([Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-tracing)) |
| `routeFromHAR(string $har, array $options = []): void` | Serve requests from a HAR file. options: url (filter), notFound ('abort'\|'fallback'), update (bool: record real traffic into the HAR instead, written on close), updateContent, updateMode ([Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-routefromhar)) |
| `clock(): Clock` | Fake time for every page of this context. ([Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-clock)) |
| `routeWebSocket(Closure\|string $url, Closure $handler): void` | Intercept WebSockets opened by any page of this context. See Page::routeWebSocket(). ([Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-routewebsocket)) |
| `serviceWorkers(): array` | Same as [Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-serviceworkers) |
| `backgroundPages(): array` | Extension background pages: not available in headless Chromium. ([Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-backgroundpages)) |
| `request(): APIRequestContext` | HTTP client that shares cookies with this context (Playwright's context.request). ([Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-request)) |
| `newPage(): Page` | Same as [Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-newpage) |
| `pages(): array` | Same as [Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-pages) |
| `expectPage(Closure $action, array $options = []): Page` | Same as [Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-expectpage) |
| `cookies(array\|string $urls = []): array` | Same as [Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-cookies) |
| `addCookies(array $cookies): void` | cookies: [['name','value','url'] or ['name','value','domain','path'], + expires, httpOnly, secure, sameSite] ([Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-addcookies)) |
| `clearCookies(array $options = []): void` | options: name, domain, path (exact strings or "/regex/") ([Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-clearcookies)) |
| `storageState(array $options = []): array` | options: path (write JSON there). Returns ['cookies' => [...], 'origins' => [...]] ([Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-storagestate)) |
| `grantPermissions(array $permissions, array $options = []): void` | options: origin ([Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-grantpermissions)) |
| `clearPermissions(): void` | Same as [Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-clearpermissions) |
| `setGeolocation(?array $geo): void` | ['latitude' =>, 'longitude' =>, 'accuracy' =>] or null ([Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-setgeolocation)) |
| `setExtraHTTPHeaders(array $headers): void` | Same as [Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-setextrahttpheaders) |
| `setOffline(bool $offline): void` | Same as [Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-setoffline) |
| `addInitScript(array\|string $script, mixed $arg = null): void` | Same as [Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-addinitscript) |
| `exposeBinding(string $name, Closure $fn): void` | Same as [Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-exposebinding) |
| `exposeFunction(string $name, Closure $fn): void` | Same as [Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-exposefunction) |
| `route(Closure\|string $url, Closure $handler, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-route) |
| `unroute(Closure\|string $url, ?Closure $handler = null): void` | Same as [Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-unroute) |
| `unrouteAll(): void` | Same as [Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-unrouteall) |
| `newCDPSession(Page $page): CDPSession` | Same as [Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-newcdpsession) |
| `isClosed(): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-isclosed) |
| `close(): void` | Same as [Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-close) |
| `on(string $event, Closure $handler): void` | Same as [Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-on) |
| `once(string $event, Closure $handler): void` | Same as [Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-once) |
| `off(string $event, ?Closure $handler = null): void` | Same as [Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-off) |
| `removeAllListeners(string $event = ''): void` | Same as [Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-removealllisteners) |
| `listenerCount(string $event): int` | Same as [Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-listenercount) |
| `waitForEvent(string $event, ?Closure $predicate = null, ?float $timeout = null): mixed` | Wait for the next $event (optionally matching $predicate). $timeout in ms; null = default. ([Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-waitforevent)) |
| `expectEvent(string $event, ?Closure $action = null, ?Closure $predicate = null, ?float $timeout = null): mixed` | Start listening, run $action, then wait: no race between trigger and event.   $popup = $page->expectEvent('popup', fn() => $page->click('a[target=_blank]')); ([Playwright](https://playwright.dev/docs/api/class-browsercontext#browsercontext-expectevent)) |

## Page

| Property | Type |
|---|---|
| `$keyboard` | `Keyboard` |
| `$mouse` | `Mouse` |
| `$touchscreen` | `Touchscreen` |
| `$sessionId` | `string` |
| `$targetId` | `string` |

| Method | Description |
|---|---|
| `setDefaultTimeout(float $ms): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-setdefaulttimeout) |
| `setDefaultNavigationTimeout(float $ms): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-setdefaultnavigationtimeout) |
| `route(Closure\|string $url, Closure $handler, array $options = []): void` | $url: glob ("**\/api/*"), "/regex/i", or Closure(string $url): bool $handler: function(Route $route, Request $request) options: times ([Playwright](https://playwright.dev/docs/api/class-page#page-route)) |
| `unroute(Closure\|string $url, ?Closure $handler = null): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-unroute) |
| `unrouteAll(): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-unrouteall) |
| `exposeBinding(string $name, Closure $fn): void` | $fn(array $source, ...$args) where $source = ['page' => Page, 'frame' => Frame, 'context' => BrowserContext] ([Playwright](https://playwright.dev/docs/api/class-page#page-exposebinding)) |
| `exposeFunction(string $name, Closure $fn): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-exposefunction) |
| `routeFromHAR(string $har, array $options = []): void` | Serve this page's requests from a HAR file; see BrowserContext::routeFromHAR() for options. ([Playwright](https://playwright.dev/docs/api/class-page#page-routefromhar)) |
| `routeWebSocket(Closure\|string $url, Closure $handler): void` | Intercept WebSockets the page opens to $url (glob, "/regex/" or Closure(string $url): bool). Must be set up before the page creates the socket. See WebSocketRoute. ([Playwright](https://playwright.dev/docs/api/class-page#page-routewebsocket)) |
| `video(): ?Video` | Video of this page when the context records video (recordVideo option), otherwise null. ([Playwright](https://playwright.dev/docs/api/class-page#page-video)) |
| `coverage(): Coverage` | JS/CSS coverage (Chromium). ([Playwright](https://playwright.dev/docs/api/class-page#page-coverage)) |
| `accessibility(): Accessibility` | Accessibility tree snapshots. ([Playwright](https://playwright.dev/docs/api/class-page#page-accessibility)) |
| `clock(): Clock` | Fake time (shared with the context): see Clock. ([Playwright](https://playwright.dev/docs/api/class-page#page-clock)) |
| `consoleMessages(): array` | Up to 200 most recent console messages. ([Playwright](https://playwright.dev/docs/api/class-page#page-consolemessages)) |
| `pageErrors(): array` | Up to 200 most recent uncaught page errors. ([Playwright](https://playwright.dev/docs/api/class-page#page-pageerrors)) |
| `requests(): array` | Up to 100 most recent network requests. ([Playwright](https://playwright.dev/docs/api/class-page#page-requests)) |
| `workers(): array` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-workers) |
| `pause(): void` | No-op: there is no Playwright Inspector without Node; kept for API parity. ([Playwright](https://playwright.dev/docs/api/class-page#page-pause)) |
| `addLocatorHandler(Locator $locator, Closure $handler, array $options = []): void` | Run $handler whenever $locator (an overlay, cookie banner, ...) is visible before an action. options: noWaitAfter (bool, default false: wait until the overlay is hidden), times (int, 0 = unlimited) ([Playwright](https://playwright.dev/docs/api/class-page#page-addlocatorhandler)) |
| `removeLocatorHandler(Locator $locator): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-removelocatorhandler) |
| `addInitScript(array\|string $script, mixed $arg = null): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-addinitscript) |
| `isClosed(): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-isclosed) |
| `close(array $options = []): void` | options: runBeforeUnload ([Playwright](https://playwright.dev/docs/api/class-page#page-close)) |
| `opener(): ?Page` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-opener) |
| `context(): BrowserContext` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-context) |
| `mainFrame(): Frame` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-mainframe) |
| `frames(): array` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-frames) |
| `frame(array\|string $selector): ?Frame` | $selector: frame name, or ['name' => ..., 'url' => glob\|regex\|Closure] ([Playwright](https://playwright.dev/docs/api/class-page#page-frame)) |
| `url(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-url) |
| `goto(string $url, array $options = []): ?Response` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-goto) |
| `reload(array $options = []): ?Response` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-reload) |
| `goBack(array $options = []): ?Response` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-goback) |
| `goForward(array $options = []): ?Response` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-goforward) |
| `waitForLoadState(string $state = 'load', array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-waitforloadstate) |
| `waitForURL(Closure\|string $url, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-waitforurl) |
| `expectNavigation(Closure $action, array $options = []): ?Response` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-expectnavigation) |
| `waitForTimeout(float $ms): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-waitfortimeout) |
| `expectRequest(Closure\|string $urlOrPredicate, Closure $action, array $options = []): Request` | Wait for a request matching glob/regex/Closure(Request). options: timeout ([Playwright](https://playwright.dev/docs/api/class-page#page-expectrequest)) |
| `expectResponse(Closure\|string $urlOrPredicate, Closure $action, array $options = []): Response` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-expectresponse) |
| `waitForRequest(Closure\|string $urlOrPredicate, array $options = []): Request` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-waitforrequest) |
| `waitForResponse(Closure\|string $urlOrPredicate, array $options = []): Response` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-waitforresponse) |
| `expectPopup(Closure $action, array $options = []): Page` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-expectpopup) |
| `expectDownload(Closure $action, array $options = []): Download` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-expectdownload) |
| `expectConsoleMessage(Closure $action, array $options = []): ConsoleMessage` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-expectconsolemessage) |
| `expectFileChooser(Closure $action, array $options = []): FileChooser` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-expectfilechooser) |
| `expectDialog(Closure $action, array $options = []): Dialog` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-expectdialog) |
| `title(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-title) |
| `content(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-content) |
| `setContent(string $html, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-setcontent) |
| `evaluate(string $js, mixed $arg = null): mixed` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-evaluate) |
| `waitForFunction(string $js, mixed $arg = null, array $options = []): mixed` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-waitforfunction) |
| `evaluateHandle(string $js, mixed $arg = null): JSHandle` | Like evaluate(), but returns a handle to the result instead of a copy. ([Playwright](https://playwright.dev/docs/api/class-page#page-evaluatehandle)) |
| `querySelector(string $selector): ?ElementHandle` | First element matching $selector (no waiting), or null. Playwright's page.$() ([Playwright](https://playwright.dev/docs/api/class-page#page-queryselector)) |
| `querySelectorAll(string $selector): array` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-queryselectorall) |
| `addScriptTag(array $options): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-addscripttag) |
| `addStyleTag(array $options): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-addstyletag) |
| `locator(string $selector, array $options = []): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-locator) |
| `getByText(string $text, array $options = []): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-getbytext) |
| `getByRole(string $role, array $options = []): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-getbyrole) |
| `getByLabel(string $text, array $options = []): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-getbylabel) |
| `getByPlaceholder(string $text, array $options = []): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-getbyplaceholder) |
| `getByAltText(string $text, array $options = []): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-getbyalttext) |
| `getByTitle(string $text, array $options = []): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-getbytitle) |
| `getByTestId(string $testId): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-getbytestid) |
| `frameLocator(string $selector): FrameLocator` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-framelocator) |
| `click(string $selector, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-click) |
| `dblclick(string $selector, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-dblclick) |
| `tap(string $selector, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-tap) |
| `fill(string $selector, string $value, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-fill) |
| `type(string $selector, string $text, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-type) |
| `press(string $selector, string $key, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-press) |
| `hover(string $selector, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-hover) |
| `focus(string $selector, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-focus) |
| `check(string $selector, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-check) |
| `uncheck(string $selector, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-uncheck) |
| `setChecked(string $selector, bool $checked, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-setchecked) |
| `selectOption(string $selector, array\|string $values, array $options = []): array` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-selectoption) |
| `setInputFiles(string $selector, array\|string $files, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-setinputfiles) |
| `dragAndDrop(string $source, string $target, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-draganddrop) |
| `dispatchEvent(string $selector, string $type, array $eventInit = [], array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-dispatchevent) |
| `textContent(string $selector, array $options = []): ?string` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-textcontent) |
| `innerText(string $selector, array $options = []): string` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-innertext) |
| `innerHTML(string $selector, array $options = []): string` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-innerhtml) |
| `getAttribute(string $selector, string $name, array $options = []): ?string` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-getattribute) |
| `inputValue(string $selector, array $options = []): string` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-inputvalue) |
| `isVisible(string $selector): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-isvisible) |
| `isHidden(string $selector): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-ishidden) |
| `isEnabled(string $selector, array $options = []): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-isenabled) |
| `isDisabled(string $selector, array $options = []): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-isdisabled) |
| `isEditable(string $selector, array $options = []): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-iseditable) |
| `isChecked(string $selector, array $options = []): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-ischecked) |
| `waitForSelector(string $selector, array $options = []): ?ElementHandle` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-waitforselector) |
| `evalOnSelector(string $selector, string $js, mixed $arg = null): mixed` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-evalonselector) |
| `evalOnSelectorAll(string $selector, string $js, mixed $arg = null): mixed` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-evalonselectorall) |
| `setViewportSize(array $size): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-setviewportsize) |
| `viewportSize(): ?array` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-viewportsize) |
| `emulateMedia(array $options = []): void` | options: media (screen\|print\|null), colorScheme, reducedMotion, forcedColors ([Playwright](https://playwright.dev/docs/api/class-page#page-emulatemedia)) |
| `setExtraHTTPHeaders(array $headers): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-setextrahttpheaders) |
| `bringToFront(): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-bringtofront) |
| `requestGC(): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-requestgc) |
| `newCDPSession(): CDPSession` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-newcdpsession) |
| `screenshot(array $options = []): string` | options: path, type (png\|jpeg\|webp), quality, fullPage, clip (x,y,width,height), omitBackground, scale (css\|device), timeout Returns image bytes. ([Playwright](https://playwright.dev/docs/api/class-page#page-screenshot)) |
| `pdf(array $options = []): string` | options: path, scale, displayHeaderFooter, headerTemplate, footerTemplate, printBackground, landscape,          pageRanges, format (A4, Letter, ...), width, height, margin (top,right,bottom,left), preferCSSPageSize, tagged, outline ([Playwright](https://playwright.dev/docs/api/class-page#page-pdf)) |
| `on(string $event, Closure $handler): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-on) |
| `once(string $event, Closure $handler): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-once) |
| `off(string $event, ?Closure $handler = null): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-off) |
| `removeAllListeners(string $event = ''): void` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-removealllisteners) |
| `listenerCount(string $event): int` | Same as [Playwright](https://playwright.dev/docs/api/class-page#page-listenercount) |
| `waitForEvent(string $event, ?Closure $predicate = null, ?float $timeout = null): mixed` | Wait for the next $event (optionally matching $predicate). $timeout in ms; null = default. ([Playwright](https://playwright.dev/docs/api/class-page#page-waitforevent)) |
| `expectEvent(string $event, ?Closure $action = null, ?Closure $predicate = null, ?float $timeout = null): mixed` | Start listening, run $action, then wait: no race between trigger and event.   $popup = $page->expectEvent('popup', fn() => $page->click('a[target=_blank]')); ([Playwright](https://playwright.dev/docs/api/class-page#page-expectevent)) |

## Frame

| Property | Type |
|---|---|
| `$id` | `string` |

| Method | Description |
|---|---|
| `page(): Page` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-page) |
| `url(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-url) |
| `name(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-name) |
| `isDetached(): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-isdetached) |
| `parentFrame(): ?Frame` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-parentframe) |
| `childFrames(): array` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-childframes) |
| `adoptToMain(string $objectId): string` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-adopttomain) |
| `goto(string $url, array $options = []): ?Response` | options: waitUntil (load\|domcontentloaded\|networkidle\|commit), timeout (ms), referer ([Playwright](https://playwright.dev/docs/api/class-frame#frame-goto)) |
| `expectNavigation(Closure $action, array $options = []): ?Response` | Run $action and wait for the navigation it triggers. options: waitUntil, timeout, url ([Playwright](https://playwright.dev/docs/api/class-frame#frame-expectnavigation)) |
| `waitForLoadState(string $state = 'load', array $options = []): void` | state: load \| domcontentloaded \| networkidle ([Playwright](https://playwright.dev/docs/api/class-frame#frame-waitforloadstate)) |
| `waitForURL(Closure\|string $url, array $options = []): void` | $url: glob, "/regex/", or Closure(string $url): bool. options: waitUntil, timeout ([Playwright](https://playwright.dev/docs/api/class-frame#frame-waitforurl)) |
| `title(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-title) |
| `content(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-content) |
| `setContent(string $html, array $options = []): void` | options: waitUntil (load\|domcontentloaded), timeout ([Playwright](https://playwright.dev/docs/api/class-frame#frame-setcontent)) |
| `evaluate(string $js, mixed $arg = null): mixed` | Expression or function source. Functions receive $arg. Runs in the page's main world. ([Playwright](https://playwright.dev/docs/api/class-frame#frame-evaluate)) |
| `evaluateHandle(string $js, mixed $arg = null): JSHandle` | Like evaluate(), but returns a handle to the result. ([Playwright](https://playwright.dev/docs/api/class-frame#frame-evaluatehandle)) |
| `querySelector(string $selector): ?ElementHandle` | First element matching $selector (no waiting), or null. ([Playwright](https://playwright.dev/docs/api/class-frame#frame-queryselector)) |
| `querySelectorAll(string $selector): array` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-queryselectorall) |
| `waitForFunction(string $js, mixed $arg = null, array $options = []): mixed` | options: timeout (ms), polling ('raf' \| ms). Returns the truthy value. ([Playwright](https://playwright.dev/docs/api/class-frame#frame-waitforfunction)) |
| `addScriptTag(array $options): void` | options: url, path, content, type ([Playwright](https://playwright.dev/docs/api/class-frame#frame-addscripttag)) |
| `addStyleTag(array $options): void` | options: url, path, content ([Playwright](https://playwright.dev/docs/api/class-frame#frame-addstyletag)) |
| `locator(string $selector, array $options = []): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-locator) |
| `getByText(string $text, array $options = []): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-getbytext) |
| `getByRole(string $role, array $options = []): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-getbyrole) |
| `getByLabel(string $text, array $options = []): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-getbylabel) |
| `getByPlaceholder(string $text, array $options = []): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-getbyplaceholder) |
| `getByAltText(string $text, array $options = []): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-getbyalttext) |
| `getByTitle(string $text, array $options = []): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-getbytitle) |
| `getByTestId(string $testId): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-getbytestid) |
| `frameLocator(string $selector): FrameLocator` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-framelocator) |
| `click(string $selector, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-click) |
| `dblclick(string $selector, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-dblclick) |
| `tap(string $selector, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-tap) |
| `fill(string $selector, string $value, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-fill) |
| `type(string $selector, string $text, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-type) |
| `press(string $selector, string $key, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-press) |
| `hover(string $selector, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-hover) |
| `focus(string $selector, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-focus) |
| `check(string $selector, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-check) |
| `uncheck(string $selector, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-uncheck) |
| `setChecked(string $selector, bool $checked, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-setchecked) |
| `selectOption(string $selector, array\|string $values, array $options = []): array` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-selectoption) |
| `setInputFiles(string $selector, array\|string $files, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-setinputfiles) |
| `dragAndDrop(string $source, string $target, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-draganddrop) |
| `dispatchEvent(string $selector, string $type, array $eventInit = [], array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-dispatchevent) |
| `textContent(string $selector, array $options = []): ?string` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-textcontent) |
| `innerText(string $selector, array $options = []): string` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-innertext) |
| `innerHTML(string $selector, array $options = []): string` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-innerhtml) |
| `getAttribute(string $selector, string $name, array $options = []): ?string` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-getattribute) |
| `inputValue(string $selector, array $options = []): string` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-inputvalue) |
| `isVisible(string $selector): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-isvisible) |
| `isHidden(string $selector): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-ishidden) |
| `isEnabled(string $selector, array $options = []): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-isenabled) |
| `isDisabled(string $selector, array $options = []): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-isdisabled) |
| `isEditable(string $selector, array $options = []): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-iseditable) |
| `isChecked(string $selector, array $options = []): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-frame#frame-ischecked) |
| `waitForSelector(string $selector, array $options = []): ?ElementHandle` | options: state (attached\|detached\|visible\|hidden), timeout. Returns the element (null for detached/hidden). ([Playwright](https://playwright.dev/docs/api/class-frame#frame-waitforselector)) |
| `evalOnSelector(string $selector, string $js, mixed $arg = null): mixed` | Run $js(element, $arg) on the first match (no waiting). ([Playwright](https://playwright.dev/docs/api/class-frame#frame-evalonselector)) |
| `evalOnSelectorAll(string $selector, string $js, mixed $arg = null): mixed` | Run $js(elements, $arg) on all matches. ([Playwright](https://playwright.dev/docs/api/class-frame#frame-evalonselectorall)) |

## Locator

Playwright Locator: lazy, strict, auto-waiting.
Selector strings use Playwright's syntax (css, text=, xpath=, role=, internal:*, >> chaining).

| Method | Description |
|---|---|
| `page(): Page` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-page) |
| `locator(Locator\|string $selector, array $options = []): Locator` | options: hasText, hasNotText, has (Locator), hasNot (Locator) ([Playwright](https://playwright.dev/docs/api/class-locator#locator-locator)) |
| `filter(array $options = []): Locator` | options: hasText, hasNotText, has, hasNot, visible ([Playwright](https://playwright.dev/docs/api/class-locator#locator-filter)) |
| `and(Locator $other): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-and) |
| `or(Locator $other): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-or) |
| `nth(int $index): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-nth) |
| `first(): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-first) |
| `last(): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-last) |
| `getByText(string $text, array $options = []): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-getbytext) |
| `getByRole(string $role, array $options = []): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-getbyrole) |
| `getByLabel(string $text, array $options = []): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-getbylabel) |
| `getByPlaceholder(string $text, array $options = []): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-getbyplaceholder) |
| `getByAltText(string $text, array $options = []): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-getbyalttext) |
| `getByTitle(string $text, array $options = []): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-getbytitle) |
| `getByTestId(string $testId): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-getbytestid) |
| `frameLocator(string $selector): FrameLocator` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-framelocator) |
| `contentFrame(): FrameLocator` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-contentframe) |
| `describe(string $description): Locator` | Label used in error messages and __toString(). ([Playwright](https://playwright.dev/docs/api/class-locator#locator-describe)) |
| `all(): array` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-all) |
| `click(array $options = []): void` | options: button, clickCount, delay, force, modifiers, position, timeout, trial ([Playwright](https://playwright.dev/docs/api/class-locator#locator-click)) |
| `dblclick(array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-dblclick) |
| `tap(array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-tap) |
| `hover(array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-hover) |
| `fill(string $value, array $options = []): void` | options: force, timeout ([Playwright](https://playwright.dev/docs/api/class-locator#locator-fill)) |
| `clear(array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-clear) |
| `pressSequentially(string $text, array $options = []): void` | Type character by character. options: delay (ms), timeout ([Playwright](https://playwright.dev/docs/api/class-locator#locator-presssequentially)) |
| `type(string $text, array $options = []): void` | @deprecated use fill() or pressSequentially() ([Playwright](https://playwright.dev/docs/api/class-locator#locator-type)) |
| `press(string $key, array $options = []): void` | options: delay, timeout ([Playwright](https://playwright.dev/docs/api/class-locator#locator-press)) |
| `focus(array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-focus) |
| `blur(array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-blur) |
| `check(array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-check) |
| `uncheck(array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-uncheck) |
| `setChecked(bool $checked, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-setchecked) |
| `selectOption(array\|string $values, array $options = []): array` | $values: "v" \| ["v1","v2"] \| ['value'=>..] \| ['label'=>..] \| ['index'=>..] \| list of those ([Playwright](https://playwright.dev/docs/api/class-locator#locator-selectoption)) |
| `selectText(array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-selecttext) |
| `setInputFiles(array\|string $files, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-setinputfiles) |
| `dragTo(Locator $target, array $options = []): void` | options: sourcePosition, targetPosition, force, timeout, steps ([Playwright](https://playwright.dev/docs/api/class-locator#locator-dragto)) |
| `scrollIntoViewIfNeeded(array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-scrollintoviewifneeded) |
| `dispatchEvent(string $type, array $eventInit = [], array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-dispatchevent) |
| `screenshot(array $options = []): string` | Same options as Page::screenshot (except fullPage/clip). Returns image bytes. ([Playwright](https://playwright.dev/docs/api/class-locator#locator-screenshot)) |
| `highlight(): void` | Draw an outline over the matching elements (debugging aid; removed on the next highlight() or navigation). ([Playwright](https://playwright.dev/docs/api/class-locator#locator-highlight)) |
| `count(): int` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-count) |
| `textContent(array $options = []): ?string` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-textcontent) |
| `innerText(array $options = []): string` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-innertext) |
| `innerHTML(array $options = []): string` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-innerhtml) |
| `getAttribute(string $name, array $options = []): ?string` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-getattribute) |
| `inputValue(array $options = []): string` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-inputvalue) |
| `allTextContents(): array` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-alltextcontents) |
| `allInnerTexts(): array` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-allinnertexts) |
| `isVisible(): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-isvisible) |
| `isHidden(): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-ishidden) |
| `isEnabled(array $options = []): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-isenabled) |
| `isDisabled(array $options = []): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-isdisabled) |
| `isEditable(array $options = []): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-iseditable) |
| `isChecked(array $options = []): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-ischecked) |
| `boundingBox(array $options = []): ?array` | ['x','y','width','height'] in main-frame viewport coordinates, or null if not visible. ([Playwright](https://playwright.dev/docs/api/class-locator#locator-boundingbox)) |
| `ariaSnapshot(array $options = []): string` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-ariasnapshot) |
| `waitFor(array $options = []): void` | options: state (attached\|detached\|visible\|hidden, default visible), timeout ([Playwright](https://playwright.dev/docs/api/class-locator#locator-waitfor)) |
| `evaluate(string $js, mixed $arg = null, array $options = []): mixed` | Run $js (a function receiving the element) in the page's main world. ([Playwright](https://playwright.dev/docs/api/class-locator#locator-evaluate)) |
| `evaluateHandle(string $js, mixed $arg = null, array $options = []): JSHandle` | Like evaluate(), but returns a handle to the result. ([Playwright](https://playwright.dev/docs/api/class-locator#locator-evaluatehandle)) |
| `elementHandle(array $options = []): ElementHandle` | Wait for the (single, strict) element and return a handle to it. options: timeout ([Playwright](https://playwright.dev/docs/api/class-locator#locator-elementhandle)) |
| `elementHandles(): array` | Same as [Playwright](https://playwright.dev/docs/api/class-locator#locator-elementhandles) |
| `evaluateAll(string $js, mixed $arg = null): mixed` | Run $js with the array of all matching elements. ([Playwright](https://playwright.dev/docs/api/class-locator#locator-evaluateall)) |

## FrameLocator

| Method | Description |
|---|---|
| `locator(Locator\|string $selector, array $options = []): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-framelocator#framelocator-locator) |
| `getByText(string $text, array $options = []): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-framelocator#framelocator-getbytext) |
| `getByRole(string $role, array $options = []): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-framelocator#framelocator-getbyrole) |
| `getByLabel(string $text, array $options = []): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-framelocator#framelocator-getbylabel) |
| `getByPlaceholder(string $text, array $options = []): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-framelocator#framelocator-getbyplaceholder) |
| `getByAltText(string $text, array $options = []): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-framelocator#framelocator-getbyalttext) |
| `getByTitle(string $text, array $options = []): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-framelocator#framelocator-getbytitle) |
| `getByTestId(string $testId): Locator` | Same as [Playwright](https://playwright.dev/docs/api/class-framelocator#framelocator-getbytestid) |
| `frameLocator(string $selector): FrameLocator` | Same as [Playwright](https://playwright.dev/docs/api/class-framelocator#framelocator-framelocator) |
| `first(): FrameLocator` | Same as [Playwright](https://playwright.dev/docs/api/class-framelocator#framelocator-first) |
| `last(): FrameLocator` | Same as [Playwright](https://playwright.dev/docs/api/class-framelocator#framelocator-last) |
| `nth(int $index): FrameLocator` | Same as [Playwright](https://playwright.dev/docs/api/class-framelocator#framelocator-nth) |

## ElementHandle

_extends [JSHandle](#jshandle)_

A reference to a DOM element (Playwright ElementHandle). Prefer Locator in new code: a handle points at one
element instance and goes stale when the page re-renders it.
Actions reuse the Locator machinery (auto-waiting, actionability) through an internal selector.

| Method | Description |
|---|---|
| `asElement(): ?ElementHandle` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-aselement) |
| `querySelector(string $selector): ?ElementHandle` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-queryselector) |
| `querySelectorAll(string $selector): array` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-queryselectorall) |
| `evalOnSelector(string $selector, string $js, mixed $arg = null): mixed` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-evalonselector) |
| `evalOnSelectorAll(string $selector, string $js, mixed $arg = null): mixed` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-evalonselectorall) |
| `waitForSelector(string $selector, array $options = []): ?ElementHandle` | options: state (attached\|detached\|visible\|hidden), timeout ([Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-waitforselector)) |
| `waitForElementState(string $state, array $options = []): void` | state: visible \| hidden \| stable \| enabled \| disabled \| editable. options: timeout ([Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-waitforelementstate)) |
| `ownerFrame(): Frame` | The frame this element belongs to. ([Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-ownerframe)) |
| `contentFrame(): ?Frame` | For <iframe>/<frame> elements: the frame inside, otherwise null. ([Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-contentframe)) |
| `click(array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-click) |
| `dblclick(array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-dblclick) |
| `tap(array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-tap) |
| `hover(array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-hover) |
| `fill(string $value, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-fill) |
| `type(string $text, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-type) |
| `press(string $key, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-press) |
| `focus(): void` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-focus) |
| `check(array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-check) |
| `uncheck(array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-uncheck) |
| `setChecked(bool $checked, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-setchecked) |
| `selectOption(array\|string $values, array $options = []): array` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-selectoption) |
| `selectText(array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-selecttext) |
| `setInputFiles(array\|string $files, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-setinputfiles) |
| `dispatchEvent(string $type, array $eventInit = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-dispatchevent) |
| `scrollIntoViewIfNeeded(array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-scrollintoviewifneeded) |
| `screenshot(array $options = []): string` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-screenshot) |
| `boundingBox(): ?array` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-boundingbox) |
| `textContent(): ?string` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-textcontent) |
| `innerText(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-innertext) |
| `innerHTML(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-innerhtml) |
| `getAttribute(string $name): ?string` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-getattribute) |
| `inputValue(array $options = []): string` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-inputvalue) |
| `isVisible(): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-isvisible) |
| `isHidden(): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-ishidden) |
| `isEnabled(): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-isenabled) |
| `isDisabled(): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-isdisabled) |
| `isEditable(): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-iseditable) |
| `isChecked(): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-elementhandle#elementhandle-ischecked) |

## JSHandle

A reference to a JavaScript value in the page (Playwright JSHandle).

| Method | Description |
|---|---|
| `evaluate(string $js, mixed $arg = null): mixed` | Run $js with this value as its first argument. ([Playwright](https://playwright.dev/docs/api/class-jshandle#jshandle-evaluate)) |
| `evaluateHandle(string $js, mixed $arg = null): JSHandle` | Same as [Playwright](https://playwright.dev/docs/api/class-jshandle#jshandle-evaluatehandle) |
| `getProperty(string $name): JSHandle` | Same as [Playwright](https://playwright.dev/docs/api/class-jshandle#jshandle-getproperty) |
| `getProperties(): array` | Same as [Playwright](https://playwright.dev/docs/api/class-jshandle#jshandle-getproperties) |
| `jsonValue(): mixed` | JSON-serializable copy of the value. ([Playwright](https://playwright.dev/docs/api/class-jshandle#jshandle-jsonvalue)) |
| `asElement(): ?ElementHandle` | Same as [Playwright](https://playwright.dev/docs/api/class-jshandle#jshandle-aselement) |
| `dispose(): void` | Same as [Playwright](https://playwright.dev/docs/api/class-jshandle#jshandle-dispose) |

## Keyboard

| Method | Description |
|---|---|
| `down(string $key): void` | Same as [Playwright](https://playwright.dev/docs/api/class-keyboard#keyboard-down) |
| `up(string $key): void` | Same as [Playwright](https://playwright.dev/docs/api/class-keyboard#keyboard-up) |
| `press(string $keys, array $options = []): void` | "Enter", "Shift+Tab", "ControlOrMeta+A" ... options: delay (ms) ([Playwright](https://playwright.dev/docs/api/class-keyboard#keyboard-press)) |
| `type(string $text, array $options = []): void` | Type text key by key (keydown/keypress/keyup per char). options: delay (ms) ([Playwright](https://playwright.dev/docs/api/class-keyboard#keyboard-type)) |
| `insertText(string $text): void` | Same as [Playwright](https://playwright.dev/docs/api/class-keyboard#keyboard-inserttext) |

## Mouse

| Method | Description |
|---|---|
| `move(float $x, float $y, array $options = []): void` | options: steps ([Playwright](https://playwright.dev/docs/api/class-mouse#mouse-move)) |
| `down(array $options = []): void` | options: button (left\|right\|middle), clickCount ([Playwright](https://playwright.dev/docs/api/class-mouse#mouse-down)) |
| `up(array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-mouse#mouse-up) |
| `click(float $x, float $y, array $options = []): void` | options: button, clickCount, delay (ms) ([Playwright](https://playwright.dev/docs/api/class-mouse#mouse-click)) |
| `dblclick(float $x, float $y, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-mouse#mouse-dblclick) |
| `wheel(float $deltaX, float $deltaY): void` | Same as [Playwright](https://playwright.dev/docs/api/class-mouse#mouse-wheel) |

## Touchscreen

| Method | Description |
|---|---|
| `tap(float $x, float $y): void` | Same as [Playwright](https://playwright.dev/docs/api/class-touchscreen#touchscreen-tap) |

## Selectors

Custom selector engines (Playwright selectors.register).

  Playwright::selectors()->register('tag', '({
      query(root, selector) { return root.querySelector(selector); },
      queryAll(root, selector) { return Array.from(root.querySelectorAll(selector)); }
  })');
  $page->locator('tag=button')->click();

Engines run in the isolated utility world (they see the DOM, not the page's JavaScript globals).

| Method | Description |
|---|---|
| `register(string $name, array\|string $script, array $options = []): void` | (or a function returning it), or ['path' => file] / ['content' => js] ([Playwright](https://playwright.dev/docs/api/class-selectors#selectors-register)) |
| `setTestIdAttribute(string $attribute): void` | Attribute used by getByTestId() (default data-testid). ([Playwright](https://playwright.dev/docs/api/class-selectors#selectors-settestidattribute)) |

## Expect

Playwright's expect().

  use function NativePlaywright\expect;
  expect($page->getByRole('heading'))->toHaveText('Welcome');
  expect($page)->toHaveURL('/\/dashboard$/');
  expect($page->locator('.spinner'))->not()->toBeVisible();
  Expect::soft($locator)->toHaveCount(3);   // collect instead of throwing
  Expect::poll(fn() => $api->get('/status')->status())->toBe(200);

| Method | Description |
|---|---|
| `static that(mixed $actual, string $message = ''): LocatorAssertions\|PageAssertions\|APIResponseAssertions\|GenericAssertions` |  |
| `static soft(mixed $actual, string $message = ''): LocatorAssertions\|PageAssertions\|APIResponseAssertions\|GenericAssertions` | Like that(), but failures are collected (see softErrors()) instead of thrown. |
| `static poll(Closure $fn, array $options = [], string $message = ''): GenericAssertions` | Re-run $fn until the matcher passes. options: timeout (ms), intervals (list of ms) |
| `static configure(array $options): void` | options: timeout (ms) |
| `static softErrors(): array` |  |
| `static clearSoftErrors(): void` |  |
| `static assertNoSoftErrors(): void` | Throw if any soft assertion failed (then clear them). |

## LocatorAssertions

expect(Locator) matchers. All retry until they pass or `timeout` (ms) expires.

| Method | Description |
|---|---|
| `toBeAttached(array $options = []): void` | options: attached (bool), timeout ([Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-tobeattached)) |
| `toBeVisible(array $options = []): void` | options: visible (bool), timeout ([Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-tobevisible)) |
| `toBeHidden(array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-tobehidden) |
| `toBeEnabled(array $options = []): void` | options: enabled (bool), timeout ([Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-tobeenabled)) |
| `toBeDisabled(array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-tobedisabled) |
| `toBeChecked(array $options = []): void` | options: checked (bool), indeterminate (bool), timeout ([Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-tobechecked)) |
| `toBeEditable(array $options = []): void` | options: editable (bool), timeout ([Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-tobeeditable)) |
| `toBeEmpty(array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-tobeempty) |
| `toBeFocused(array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-tobefocused) |
| `toBeInViewport(array $options = []): void` | options: ratio (0..1), timeout ([Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-tobeinviewport)) |
| `toHaveText(array\|string $expected, array $options = []): void` | Full text match (whitespace-normalized). A list checks every matching element in order. options: ignoreCase, useInnerText, timeout ([Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-tohavetext)) |
| `toContainText(array\|string $expected, array $options = []): void` | Substring match. options: ignoreCase, useInnerText, timeout ([Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-tocontaintext)) |
| `toHaveValue(string $expected, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-tohavevalue) |
| `toHaveValues(array $expected, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-tohavevalues) |
| `toHaveAttribute(string $name, ?string $value = null, array $options = []): void` | Without $value: the attribute must exist. options: ignoreCase, timeout ([Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-tohaveattribute)) |
| `toHaveClass(array\|string $expected, array $options = []): void` | Full class attribute match (or one per element for a list). ([Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-tohaveclass)) |
| `toContainClass(array\|string $expected, array $options = []): void` | The element has all of these classes ("a b" or ['a', 'b']). ([Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-tocontainclass)) |
| `toHaveCSS(string $name, string $value, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-tohavecss) |
| `toHaveId(string $id, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-tohaveid) |
| `toHaveCount(int $count, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-tohavecount) |
| `toHaveJSProperty(string $name, mixed $value, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-tohavejsproperty) |
| `toHaveRole(string $role, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-tohaverole) |
| `toHaveAccessibleName(string $name, array $options = []): void` | options: ignoreCase, timeout ([Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-tohaveaccessiblename)) |
| `toHaveAccessibleDescription(string $description, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-tohaveaccessibledescription) |
| `toHaveAccessibleErrorMessage(string $message, array $options = []): void` | Same as [Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-tohaveaccessibleerrormessage) |
| `toMatchAriaSnapshot(string $template, array $options = []): void` | ARIA snapshot template, e.g.   - heading "Welcome" [level=1]   - list:     - listitem: Apple Partial: nodes not mentioned in the template are ignored. ([Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-tomatchariasnapshot)) |
| `toHaveScreenshot(string $name = '', array $options = []): void` | See PageAssertions::toHaveScreenshot(). ([Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-tohavescreenshot)) |
| `not(): static` | Negate the next matcher: expect($x)->not()->toBeVisible() ([Playwright](https://playwright.dev/docs/api/class-locatorassertions#locatorassertions-not)) |

## PageAssertions

expect(Page) matchers.

| Method | Description |
|---|---|
| `toHaveTitle(string $expected, array $options = []): void` | options: timeout ([Playwright](https://playwright.dev/docs/api/class-pageassertions#pageassertions-tohavetitle)) |
| `toHaveURL(Closure\|string $expected, array $options = []): void` | $expected: exact URL (relative URLs resolve against baseURL), "/regex/flags", or Closure(string $url): bool. options: ignoreCase, timeout ([Playwright](https://playwright.dev/docs/api/class-pageassertions#pageassertions-tohaveurl)) |
| `toHaveScreenshot(string $name = '', array $options = []): void` | Compare a screenshot with the stored baseline (written on first run). $name: file name of the baseline (default: derived from the calling test). options: path (baseline file), fullPage, clip, mask (list<Locator>), maxDiffPixels, maxDiffPixelRatio,          threshold (0..1, default 0.2), animations ('disabled'), timeout, update (bool) ([Playwright](https://playwright.dev/docs/api/class-pageassertions#pageassertions-tohavescreenshot)) |
| `not(): static` | Negate the next matcher: expect($x)->not()->toBeVisible() ([Playwright](https://playwright.dev/docs/api/class-pageassertions#pageassertions-not)) |

## APIResponseAssertions

expect(Response|APIResponse) matchers.

| Method | Description |
|---|---|
| `toBeOK(): void` | Status code is 2xx. ([Playwright](https://playwright.dev/docs/api/class-apiresponseassertions#apiresponseassertions-tobeok)) |
| `not(): static` | Negate the next matcher: expect($x)->not()->toBeVisible() ([Playwright](https://playwright.dev/docs/api/class-apiresponseassertions#apiresponseassertions-not)) |

## GenericAssertions

expect(value) matchers (Jest-style, as in Playwright Test), and Expect::poll(fn).
In poll mode every matcher re-runs the closure until it passes or times out.

| Method | Description |
|---|---|
| `toBe(mixed $expected): void` | Same as [Playwright](https://playwright.dev/docs/api/class-genericassertions#genericassertions-tobe) |
| `toEqual(mixed $expected): void` | Recursive equality; associative key order does not matter. ([Playwright](https://playwright.dev/docs/api/class-genericassertions#genericassertions-toequal)) |
| `toStrictEqual(mixed $expected): void` | Recursive equality that also compares types and list-vs-map shape. ([Playwright](https://playwright.dev/docs/api/class-genericassertions#genericassertions-tostrictequal)) |
| `toBeTruthy(): void` | Same as [Playwright](https://playwright.dev/docs/api/class-genericassertions#genericassertions-tobetruthy) |
| `toBeFalsy(): void` | Same as [Playwright](https://playwright.dev/docs/api/class-genericassertions#genericassertions-tobefalsy) |
| `toBeNull(): void` | Same as [Playwright](https://playwright.dev/docs/api/class-genericassertions#genericassertions-tobenull) |
| `toBeDefined(): void` | Same as [Playwright](https://playwright.dev/docs/api/class-genericassertions#genericassertions-tobedefined) |
| `toBeUndefined(): void` | Same as [Playwright](https://playwright.dev/docs/api/class-genericassertions#genericassertions-tobeundefined) |
| `toBeNaN(): void` | Same as [Playwright](https://playwright.dev/docs/api/class-genericassertions#genericassertions-tobenan) |
| `toBeInstanceOf(string $class): void` | Same as [Playwright](https://playwright.dev/docs/api/class-genericassertions#genericassertions-tobeinstanceof) |
| `toBeGreaterThan(int\|float $n): void` | Same as [Playwright](https://playwright.dev/docs/api/class-genericassertions#genericassertions-tobegreaterthan) |
| `toBeGreaterThanOrEqual(int\|float $n): void` | Same as [Playwright](https://playwright.dev/docs/api/class-genericassertions#genericassertions-tobegreaterthanorequal) |
| `toBeLessThan(int\|float $n): void` | Same as [Playwright](https://playwright.dev/docs/api/class-genericassertions#genericassertions-tobelessthan) |
| `toBeLessThanOrEqual(int\|float $n): void` | Same as [Playwright](https://playwright.dev/docs/api/class-genericassertions#genericassertions-tobelessthanorequal) |
| `toBeCloseTo(float $expected, int $digits = 2): void` | \|actual - expected\| < 10^-digits / 2 ([Playwright](https://playwright.dev/docs/api/class-genericassertions#genericassertions-tobecloseto)) |
| `toContain(mixed $item): void` | Substring of a string, or element (===) of an array. ([Playwright](https://playwright.dev/docs/api/class-genericassertions#genericassertions-tocontain)) |
| `toContainEqual(mixed $item): void` | Array contains an element equal (toEqual) to $item. ([Playwright](https://playwright.dev/docs/api/class-genericassertions#genericassertions-tocontainequal)) |
| `toHaveLength(int $length): void` | count() of an array/Countable, or mb_strlen() of a string. ([Playwright](https://playwright.dev/docs/api/class-genericassertions#genericassertions-tohavelength)) |
| `toHaveProperty(string $path, mixed ...$value): void` | "a.b.0.c" path exists (and equals $value when given). ([Playwright](https://playwright.dev/docs/api/class-genericassertions#genericassertions-tohaveproperty)) |
| `toMatch(string $pattern): void` | String matches "/regex/flags" (or contains $pattern when it is not a regex). ([Playwright](https://playwright.dev/docs/api/class-genericassertions#genericassertions-tomatch)) |
| `toMatchObject(array $expected): void` | Every key in $expected exists in the value with an equal value (recursively). ([Playwright](https://playwright.dev/docs/api/class-genericassertions#genericassertions-tomatchobject)) |
| `toThrow(?string $classOrMessage = null): void` | Value is a Closure that throws (optionally: an instance of $class / message containing $message). ([Playwright](https://playwright.dev/docs/api/class-genericassertions#genericassertions-tothrow)) |
| `not(): static` | Negate the next matcher: expect($x)->not()->toBeVisible() ([Playwright](https://playwright.dev/docs/api/class-genericassertions#genericassertions-not)) |

## ExpectError

_extends [](#)_

A failed expect() assertion. Extends \AssertionError so test frameworks report it as a failure.

## Request

| Property | Type |
|---|---|
| `$id` | `string` |

| Method | Description |
|---|---|
| `url(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-request#request-url) |
| `method(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-request#request-method) |
| `headers(): array` | lower-cased header names ([Playwright](https://playwright.dev/docs/api/class-request#request-headers)) |
| `headersArray(): array` | Same as [Playwright](https://playwright.dev/docs/api/class-request#request-headersarray) |
| `allHeaders(): array` | Same as [Playwright](https://playwright.dev/docs/api/class-request#request-allheaders) |
| `headerValue(string $name): ?string` | Same as [Playwright](https://playwright.dev/docs/api/class-request#request-headervalue) |
| `postData(): ?string` | Same as [Playwright](https://playwright.dev/docs/api/class-request#request-postdata) |
| `postDataJSON(): mixed` | Same as [Playwright](https://playwright.dev/docs/api/class-request#request-postdatajson) |
| `resourceType(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-request#request-resourcetype) |
| `isNavigationRequest(): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-request#request-isnavigationrequest) |
| `frame(): ?Frame` | Same as [Playwright](https://playwright.dev/docs/api/class-request#request-frame) |
| `page(): ?Page` | Same as [Playwright](https://playwright.dev/docs/api/class-request#request-page) |
| `redirectedFrom(): ?Request` | Same as [Playwright](https://playwright.dev/docs/api/class-request#request-redirectedfrom) |
| `redirectedTo(): ?Request` | Same as [Playwright](https://playwright.dev/docs/api/class-request#request-redirectedto) |
| `serviceWorker(): mixed` | Service worker that issued this request (requests from pages: null). ([Playwright](https://playwright.dev/docs/api/class-request#request-serviceworker)) |
| `response(): ?Response` | null if not yet received / failed. Does not wait (use page->expectResponse for that). ([Playwright](https://playwright.dev/docs/api/class-request#request-response)) |
| `failure(): ?array` | ['errorText' => ...] or null ([Playwright](https://playwright.dev/docs/api/class-request#request-failure)) |
| `timing(): array` | Same as [Playwright](https://playwright.dev/docs/api/class-request#request-timing) |
| `sizes(): array` | Same as [Playwright](https://playwright.dev/docs/api/class-request#request-sizes) |

## Response

| Method | Description |
|---|---|
| `url(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-response#response-url) |
| `status(): int` | Same as [Playwright](https://playwright.dev/docs/api/class-response#response-status) |
| `statusText(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-response#response-statustext) |
| `ok(): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-response#response-ok) |
| `headers(): array` | Same as [Playwright](https://playwright.dev/docs/api/class-response#response-headers) |
| `headersArray(): array` | Same as [Playwright](https://playwright.dev/docs/api/class-response#response-headersarray) |
| `allHeaders(): array` | Same as [Playwright](https://playwright.dev/docs/api/class-response#response-allheaders) |
| `headerValue(string $name): ?string` | Same as [Playwright](https://playwright.dev/docs/api/class-response#response-headervalue) |
| `headerValues(string $name): array` | Same as [Playwright](https://playwright.dev/docs/api/class-response#response-headervalues) |
| `request(): Request` | Same as [Playwright](https://playwright.dev/docs/api/class-response#response-request) |
| `frame(): ?Frame` | Same as [Playwright](https://playwright.dev/docs/api/class-response#response-frame) |
| `fromServiceWorker(): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-response#response-fromserviceworker) |
| `serverAddr(): ?array` | Same as [Playwright](https://playwright.dev/docs/api/class-response#response-serveraddr) |
| `securityDetails(): ?array` | Same as [Playwright](https://playwright.dev/docs/api/class-response#response-securitydetails) |
| `finished(): ?string` | Waits until the body is fully received. ([Playwright](https://playwright.dev/docs/api/class-response#response-finished)) |
| `body(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-response#response-body) |
| `text(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-response#response-text) |
| `json(): mixed` | Same as [Playwright](https://playwright.dev/docs/api/class-response#response-json) |

## Route

| Method | Description |
|---|---|
| `request(): Request` | Same as [Playwright](https://playwright.dev/docs/api/class-route#route-request) |
| `isHandled(): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-route#route-ishandled) |
| `abort(string $errorCode = 'failed'): void` | errorCode: aborted\|accessdenied\|addressunreachable\|blockedbyclient\|blockedbyresponse\|connectionaborted\|connectionclosed\|connectionfailed\|connectionrefused\|connectionreset\|internetdisconnected\|namenotresolved\|timedout\|failed ([Playwright](https://playwright.dev/docs/api/class-route#route-abort)) |
| `continue(array $overrides = []): void` | overrides: url, method, headers (assoc), postData ([Playwright](https://playwright.dev/docs/api/class-route#route-continue)) |
| `fallback(array $overrides = []): void` | Let the next matching route handler (or the network) take it. ([Playwright](https://playwright.dev/docs/api/class-route#route-fallback)) |
| `fetch(array $options = []): APIResponse` | Perform the request (with optional overrides) and return the response without fulfilling the route, so it can be modified and passed to fulfill(['response' => ...]). options: url, method, headers, postData, maxRedirects, maxRetries, timeout ([Playwright](https://playwright.dev/docs/api/class-route#route-fetch)) |
| `fulfill(array $options = []): void` | options: status, headers, contentType, body (string), json (mixed), path, response (APIResponse from fetch()) ([Playwright](https://playwright.dev/docs/api/class-route#route-fulfill)) |

## WebSocket

A WebSocket opened by the page (observation only; see routeWebSocket() to intercept).
Events: framesent (array{payload:string, binary:bool}), framereceived (same), socketerror (string), close

| Method | Description |
|---|---|
| `url(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-websocket#websocket-url) |
| `isClosed(): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-websocket#websocket-isclosed) |
| `on(string $event, Closure $handler): void` | Same as [Playwright](https://playwright.dev/docs/api/class-websocket#websocket-on) |
| `once(string $event, Closure $handler): void` | Same as [Playwright](https://playwright.dev/docs/api/class-websocket#websocket-once) |
| `off(string $event, ?Closure $handler = null): void` | Same as [Playwright](https://playwright.dev/docs/api/class-websocket#websocket-off) |
| `removeAllListeners(string $event = ''): void` | Same as [Playwright](https://playwright.dev/docs/api/class-websocket#websocket-removealllisteners) |
| `listenerCount(string $event): int` | Same as [Playwright](https://playwright.dev/docs/api/class-websocket#websocket-listenercount) |
| `waitForEvent(string $event, ?Closure $predicate = null, ?float $timeout = null): mixed` | Wait for the next $event (optionally matching $predicate). $timeout in ms; null = default. ([Playwright](https://playwright.dev/docs/api/class-websocket#websocket-waitforevent)) |
| `expectEvent(string $event, ?Closure $action = null, ?Closure $predicate = null, ?float $timeout = null): mixed` | Start listening, run $action, then wait: no race between trigger and event.   $popup = $page->expectEvent('popup', fn() => $page->click('a[target=_blank]')); ([Playwright](https://playwright.dev/docs/api/class-websocket#websocket-expectevent)) |

## WebSocketRoute

An intercepted WebSocket (Playwright WebSocketRoute).

  $page->routeWebSocket('ws://example.com/chat', function (WebSocketRoute $ws) {
      $ws->onMessage(fn(string $m) => $ws->send($m === 'ping' ? 'pong' : $m));      // mock the server
  });
  $page->routeWebSocket('**\/live', function (WebSocketRoute $ws) {
      $server = $ws->connectToServer();                                             // proxy to the real server
      $ws->onMessage(fn(string $m) => $server->send(strtoupper($m)));
  });

The page side ($ws) talks to the page; connectToServer() returns the server side. Without an onMessage()
handler, messages flow straight through to the other side.

| Method | Description |
|---|---|
| `url(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-websocketroute#websocketroute-url) |
| `onMessage(Closure $handler): void` | Handle messages coming from this side (page or server) instead of forwarding them. ([Playwright](https://playwright.dev/docs/api/class-websocketroute#websocketroute-onmessage)) |
| `onClose(Closure $handler): void` | $handler(?int $code, ?string $reason). Without it, closing one side closes the other. ([Playwright](https://playwright.dev/docs/api/class-websocketroute#websocketroute-onclose)) |
| `send(string $message, bool $binary = false): void` | Send a message to this side (the page, or the server for the server side). ([Playwright](https://playwright.dev/docs/api/class-websocketroute#websocketroute-send)) |
| `close(array $options = []): void` | options: code (int), reason (string) ([Playwright](https://playwright.dev/docs/api/class-websocketroute#websocketroute-close)) |
| `connectToServer(): WebSocketRoute` | Connect the intercepted page socket to the real server; returns the server side. ([Playwright](https://playwright.dev/docs/api/class-websocketroute#websocketroute-connecttoserver)) |

## APIRequest

Playwright::request(): factory for standalone HTTP clients.

| Method | Description |
|---|---|
| `newContext(array $options = []): APIRequestContext` | See APIRequestContext::__construct() for options. ([Playwright](https://playwright.dev/docs/api/class-apirequest#apirequest-newcontext)) |

## APIRequestContext

HTTP client with Playwright's APIRequestContext API.
Standalone (Playwright::request()->newContext()) it keeps its own cookie jar; from $context->request() it
shares cookies with the browser context in both directions.
Uses PHP's own stream wrapper (no ext-curl needed). Under Swoole, enable runtime hooks to make calls non-blocking.

| Method | Description |
|---|---|
| `get(string $url, array $options = []): APIResponse` | options: params, headers, data, form, multipart, timeout, failOnStatusCode, ignoreHTTPSErrors, maxRedirects, maxRetries ([Playwright](https://playwright.dev/docs/api/class-apirequestcontext#apirequestcontext-get)) |
| `head(string $url, array $options = []): APIResponse` | Same as [Playwright](https://playwright.dev/docs/api/class-apirequestcontext#apirequestcontext-head) |
| `post(string $url, array $options = []): APIResponse` | Same as [Playwright](https://playwright.dev/docs/api/class-apirequestcontext#apirequestcontext-post) |
| `put(string $url, array $options = []): APIResponse` | Same as [Playwright](https://playwright.dev/docs/api/class-apirequestcontext#apirequestcontext-put) |
| `patch(string $url, array $options = []): APIResponse` | Same as [Playwright](https://playwright.dev/docs/api/class-apirequestcontext#apirequestcontext-patch) |
| `delete(string $url, array $options = []): APIResponse` | Same as [Playwright](https://playwright.dev/docs/api/class-apirequestcontext#apirequestcontext-delete) |
| `fetch(Request\|string $urlOrRequest, array $options = []): APIResponse` | options: method, params (array\|string), headers, data (string\|array -> JSON), form (array), multipart (array; files as          ['name'=>, 'mimeType'=>, 'buffer'=>]), timeout (ms), failOnStatusCode, ignoreHTTPSErrors, maxRedirects, maxRetries ([Playwright](https://playwright.dev/docs/api/class-apirequestcontext#apirequestcontext-fetch)) |
| `storageState(array $options = []): array` | options: path. Returns ['cookies' => [...], 'origins' => [...]] ([Playwright](https://playwright.dev/docs/api/class-apirequestcontext#apirequestcontext-storagestate)) |
| `dispose(): void` | Same as [Playwright](https://playwright.dev/docs/api/class-apirequestcontext#apirequestcontext-dispose) |

## APIResponse

Response of an APIRequestContext call.

| Method | Description |
|---|---|
| `url(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-apiresponse#apiresponse-url) |
| `status(): int` | Same as [Playwright](https://playwright.dev/docs/api/class-apiresponse#apiresponse-status) |
| `statusText(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-apiresponse#apiresponse-statustext) |
| `ok(): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-apiresponse#apiresponse-ok) |
| `headers(): array` | Lower-cased names; repeated headers joined with ", " (set-cookie with "\n"). ([Playwright](https://playwright.dev/docs/api/class-apiresponse#apiresponse-headers)) |
| `headersArray(): array` | Same as [Playwright](https://playwright.dev/docs/api/class-apiresponse#apiresponse-headersarray) |
| `body(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-apiresponse#apiresponse-body) |
| `text(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-apiresponse#apiresponse-text) |
| `json(): mixed` | Same as [Playwright](https://playwright.dev/docs/api/class-apiresponse#apiresponse-json) |
| `dispose(): void` | Free the body. ([Playwright](https://playwright.dev/docs/api/class-apiresponse#apiresponse-dispose)) |

## ConsoleMessage

| Method | Description |
|---|---|
| `type(): string` | log \| debug \| info \| error \| warning \| dir \| table \| trace \| clear \| assert \| ... ([Playwright](https://playwright.dev/docs/api/class-consolemessage#consolemessage-type)) |
| `text(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-consolemessage#consolemessage-text) |
| `args(): array` | The console call's arguments as handles (Playwright: msg.args()), e.g. $msg->args()[0]->jsonValue(). ([Playwright](https://playwright.dev/docs/api/class-consolemessage#consolemessage-args)) |
| `location(): array` | ['url' => ..., 'lineNumber' => ..., 'columnNumber' => ...] ([Playwright](https://playwright.dev/docs/api/class-consolemessage#consolemessage-location)) |
| `page(): ?Page` | Same as [Playwright](https://playwright.dev/docs/api/class-consolemessage#consolemessage-page) |

## Dialog

| Method | Description |
|---|---|
| `type(): string` | alert \| beforeunload \| confirm \| prompt ([Playwright](https://playwright.dev/docs/api/class-dialog#dialog-type)) |
| `message(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-dialog#dialog-message) |
| `defaultValue(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-dialog#dialog-defaultvalue) |
| `page(): Page` | Same as [Playwright](https://playwright.dev/docs/api/class-dialog#dialog-page) |
| `isHandled(): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-dialog#dialog-ishandled) |
| `accept(string $promptText = ''): void` | Same as [Playwright](https://playwright.dev/docs/api/class-dialog#dialog-accept) |
| `dismiss(): void` | Same as [Playwright](https://playwright.dev/docs/api/class-dialog#dialog-dismiss) |

## Download

| Method | Description |
|---|---|
| `url(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-download#download-url) |
| `suggestedFilename(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-download#download-suggestedfilename) |
| `page(): Page` | Same as [Playwright](https://playwright.dev/docs/api/class-download#download-page) |
| `path(): ?string` | Path of the downloaded file (waits for completion); null if it failed. ([Playwright](https://playwright.dev/docs/api/class-download#download-path)) |
| `failure(): ?string` | Same as [Playwright](https://playwright.dev/docs/api/class-download#download-failure) |
| `saveAs(string $path): void` | Same as [Playwright](https://playwright.dev/docs/api/class-download#download-saveas) |
| `createReadStream(): mixed` | Same as [Playwright](https://playwright.dev/docs/api/class-download#download-createreadstream) |
| `cancel(): void` | Same as [Playwright](https://playwright.dev/docs/api/class-download#download-cancel) |
| `delete(): void` | Same as [Playwright](https://playwright.dev/docs/api/class-download#download-delete) |

## FileChooser

| Method | Description |
|---|---|
| `page(): Page` | Same as [Playwright](https://playwright.dev/docs/api/class-filechooser#filechooser-page) |
| `isMultiple(): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-filechooser#filechooser-ismultiple) |
| `setFiles(array\|string $files): void` | Same as [Playwright](https://playwright.dev/docs/api/class-filechooser#filechooser-setfiles) |

## JSError

An uncaught exception in the page ('pageerror' event).

| Method | Description |
|---|---|
| `name(): string` |  |
| `message(): string` |  |
| `stack(): string` |  |

## Worker

A dedicated web worker or a service worker (Playwright Worker). Events: close

| Property | Type |
|---|---|
| `$sessionId` | `string` |

| Method | Description |
|---|---|
| `url(): string` | Same as [Playwright](https://playwright.dev/docs/api/class-worker#worker-url) |
| `isClosed(): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-worker#worker-isclosed) |
| `evaluate(string $js, mixed $arg = null): mixed` | Expression or function source, evaluated in the worker. ([Playwright](https://playwright.dev/docs/api/class-worker#worker-evaluate)) |
| `evaluateHandle(string $js, mixed $arg = null): JSHandle` | Same as [Playwright](https://playwright.dev/docs/api/class-worker#worker-evaluatehandle) |
| `on(string $event, Closure $handler): void` | Same as [Playwright](https://playwright.dev/docs/api/class-worker#worker-on) |
| `once(string $event, Closure $handler): void` | Same as [Playwright](https://playwright.dev/docs/api/class-worker#worker-once) |
| `off(string $event, ?Closure $handler = null): void` | Same as [Playwright](https://playwright.dev/docs/api/class-worker#worker-off) |
| `removeAllListeners(string $event = ''): void` | Same as [Playwright](https://playwright.dev/docs/api/class-worker#worker-removealllisteners) |
| `listenerCount(string $event): int` | Same as [Playwright](https://playwright.dev/docs/api/class-worker#worker-listenercount) |
| `waitForEvent(string $event, ?Closure $predicate = null, ?float $timeout = null): mixed` | Wait for the next $event (optionally matching $predicate). $timeout in ms; null = default. ([Playwright](https://playwright.dev/docs/api/class-worker#worker-waitforevent)) |
| `expectEvent(string $event, ?Closure $action = null, ?Closure $predicate = null, ?float $timeout = null): mixed` | Start listening, run $action, then wait: no race between trigger and event.   $popup = $page->expectEvent('popup', fn() => $page->click('a[target=_blank]')); ([Playwright](https://playwright.dev/docs/api/class-worker#worker-expectevent)) |

## Video

Video of a page (context option recordVideo => ['dir' => ..., 'size' => ['width','height']]).
Frames come from the page screencast and are encoded to WebM (VP8) by ffmpeg, which must be installed
(apt-get install ffmpeg / brew install ffmpeg) or given with NATIVE_PLAYWRIGHT_FFMPEG.
The file is complete once the page is closed.

| Method | Description |
|---|---|
| `static ffmpeg(): string` | Path to a working ffmpeg, or an Exception explaining how to get one. ([Playwright](https://playwright.dev/docs/api/class-video#video-ffmpeg)) |
| `path(): string` | Where the video is (or will be) written. ([Playwright](https://playwright.dev/docs/api/class-video#video-path)) |
| `saveAs(string $path): void` | Copy the video once the page has been closed. ([Playwright](https://playwright.dev/docs/api/class-video#video-saveas)) |
| `delete(): void` | Same as [Playwright](https://playwright.dev/docs/api/class-video#video-delete) |

## CDPSession

Raw CDP access for things the high-level API does not cover.

| Method | Description |
|---|---|
| `send(string $method, array $params = []): array` | Same as [Playwright](https://playwright.dev/docs/api/class-cdpsession#cdpsession-send) |
| `on(string $method, Closure $handler): void` | $handler(array $params) for every event named $method on this session. ([Playwright](https://playwright.dev/docs/api/class-cdpsession#cdpsession-on)) |
| `detach(): void` | Stop listening and refuse further send() calls. ([Playwright](https://playwright.dev/docs/api/class-cdpsession#cdpsession-detach)) |

## Tracing

Playwright tracing ($context->tracing()): writes a trace.zip for Playwright's Trace Viewer
(npx playwright show-trace trace.zip, or https://trace.playwright.dev).

  $context->tracing()->start(['screenshots' => true, 'snapshots' => true]);
  ... test ...
  $context->tracing()->stop(['path' => 'trace.zip']);

Records actions (with errors), expect() steps, groups, screencast frames, DOM snapshots before/after
actions, console messages and network traffic. Needs the zip extension to write the archive.

| Method | Description |
|---|---|
| `isRecording(): bool` | Same as [Playwright](https://playwright.dev/docs/api/class-tracing#tracing-isrecording) |
| `start(array $options = []): void` | options: name, title, screenshots (bool), snapshots (bool), sources (accepted, ignored) ([Playwright](https://playwright.dev/docs/api/class-tracing#tracing-start)) |
| `startChunk(array $options = []): void` | Start a new chunk (one trace file per chunk) without restarting tracing. options: name, title ([Playwright](https://playwright.dev/docs/api/class-tracing#tracing-startchunk)) |
| `group(string $name, array $options = []): void` | Group the following actions under $name in the trace viewer (until groupEnd()). ([Playwright](https://playwright.dev/docs/api/class-tracing#tracing-group)) |
| `groupEnd(): void` | Same as [Playwright](https://playwright.dev/docs/api/class-tracing#tracing-groupend) |
| `stopChunk(array $options = []): void` | Finish the current chunk. options: path (trace.zip to write) ([Playwright](https://playwright.dev/docs/api/class-tracing#tracing-stopchunk)) |
| `stop(array $options = []): void` | Stop tracing. options: path (trace.zip to write) ([Playwright](https://playwright.dev/docs/api/class-tracing#tracing-stop)) |

## Clock

Fake time for pages (Playwright Clock), available as $context->clock() and $page->clock().

  $page->clock()->install(['time' => '2024-02-02T08:00:00']);
  $page->goto('/');
  $page->clock()->pauseAt('2024-02-02T10:00:00');
  $page->clock()->fastForward('30:00');
  $page->clock()->runFor(2000);

Times are a Unix timestamp in milliseconds (int/float), a date string, or a DateTimeInterface.
Durations are milliseconds or "mm:ss" / "hh:mm:ss" strings.
The state is replayed into every new document of the context.

| Method | Description |
|---|---|
| `install(array $options = []): void` | Install fake timers. options: time (start time, default now). Time keeps flowing until pauseAt(). ([Playwright](https://playwright.dev/docs/api/class-clock#clock-install)) |
| `fastForward(string\|int\|float $ticks): void` | Jump forward, firing each due timer at most once. ([Playwright](https://playwright.dev/docs/api/class-clock#clock-fastforward)) |
| `runFor(string\|int\|float $ticks): void` | Advance time, firing every timer that comes due (in order, including ones scheduled meanwhile). ([Playwright](https://playwright.dev/docs/api/class-clock#clock-runfor)) |
| `pauseAt(DateTimeInterface\|string\|int\|float $time): void` | Jump to $time firing due timers, then stop time. ([Playwright](https://playwright.dev/docs/api/class-clock#clock-pauseat)) |
| `resume(): void` | Let time flow again after pauseAt(). ([Playwright](https://playwright.dev/docs/api/class-clock#clock-resume)) |
| `setFixedTime(DateTimeInterface\|string\|int\|float $time): void` | Date.now() and new Date() always return $time; timers keep running. ([Playwright](https://playwright.dev/docs/api/class-clock#clock-setfixedtime)) |
| `setSystemTime(DateTimeInterface\|string\|int\|float $time): void` | Change the current time without firing timers. ([Playwright](https://playwright.dev/docs/api/class-clock#clock-setsystemtime)) |

## Coverage

JS and CSS coverage of a page ($page->coverage()), in the same format as Playwright (Chromium only).

| Method | Description |
|---|---|
| `startJSCoverage(array $options = []): void` | options: resetOnNavigation (default true), reportAnonymousScripts (default false) ([Playwright](https://playwright.dev/docs/api/class-coverage#coverage-startjscoverage)) |
| `stopJSCoverage(): array` | Same as [Playwright](https://playwright.dev/docs/api/class-coverage#coverage-stopjscoverage) |
| `startCSSCoverage(array $options = []): void` | options: resetOnNavigation (default true) ([Playwright](https://playwright.dev/docs/api/class-coverage#coverage-startcsscoverage)) |
| `stopCSSCoverage(): array` | Same as [Playwright](https://playwright.dev/docs/api/class-coverage#coverage-stopcsscoverage) |

## Accessibility

$page->accessibility()->snapshot(): the accessibility tree as Playwright returns it (deprecated in Playwright; prefer ariaSnapshot).

| Method | Description |
|---|---|
| `snapshot(array $options = []): ?array` | options: interestingOnly (default true), root (ElementHandle) ([Playwright](https://playwright.dev/docs/api/class-accessibility#accessibility-snapshot)) |

## Exception

_extends [](#)_

## TimeoutError

_extends [Exception](#exception)_


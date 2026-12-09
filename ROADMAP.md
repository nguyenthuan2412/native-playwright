# Roadmap to 1.0.0

Goal: the full API of the latest Playwright library for Node.js (Chromium), plus `expect()` assertions,
fully tested on PHP 8.1 – 8.6 (NTS and ZTS), blocking and Swoole modes. No release until 1.0.0.

Out of scope (not possible or not part of the library): Firefox and WebKit (Playwright ships patched
builds of those browsers with their own protocols), Electron and Android APIs, Playwright Test tooling
(test runner, codegen, UI mode, HTML reporter).

Legend: [x] done and covered by e2e tests, [ ] to do.

## Milestone 1 — core API gaps

- [x] `expect()` assertions with auto-retry: locator (`toBeVisible`, `toBeHidden`, `toBeEnabled`, `toBeDisabled`,
      `toBeChecked`, `toBeEditable`, `toBeEmpty`, `toBeFocused`, `toBeAttached`, `toBeInViewport`, `toHaveText`,
      `toContainText`, `toHaveValue`, `toHaveValues`, `toHaveAttribute`, `toHaveClass`, `toContainClass`, `toHaveCSS`,
      `toHaveId`, `toHaveCount`, `toHaveJSProperty`, `toHaveRole`, `toHaveAccessibleName`,
      `toHaveAccessibleDescription`, `toHaveAccessibleErrorMessage`, `toMatchAriaSnapshot`, `toHaveScreenshot`),
      page (`toHaveTitle`, `toHaveURL`, `toHaveScreenshot`), API response (`toBeOK`), `not`, `soft`, custom timeout/message
- [x] `JSHandle` / `ElementHandle` (`evaluateHandle`, `$`, `$$`, `$eval`, `$$eval`, `jsonValue`, `getProperty`,
      `getProperties`, `asElement`, `dispose`, element actions and queries, `locator.elementHandle(s)`)
- [x] `selectors.register()` custom selector engines; `selectors.setTestIdAttribute()`
- [x] Launch `channel` (`chrome`, `chrome-beta`, `msedge`, …), `env`
- [x] `handleSIGINT/TERM/HUP`, `tracesDir`
- [x] Page: `addLocatorHandler`/`removeLocatorHandler`, `consoleMessages()`, `pageErrors()`, `requests()`,
      `isClosed`, `opener`, `pause` (no-op), `requestGC` — `workers()` gets real data in Milestone 3
- [x] Request/Response: `headersArray()`, `allHeaders()`, `serviceWorker()`, `existingResponse`,
      `Response::headersArray()`, `securityDetails()`, `serverAddr()`
- [x] Locator: `elementHandle(s)`, `evaluateHandle`, `highlight`, `describe`, `pressSequentially` options parity

## Milestone 2 — HTTP

- [x] `APIRequest` (`Playwright::request()->newContext()`), `APIRequestContext` (`fetch`, `get`, `post`, `put`,
      `patch`, `delete`, `head`, `storageState`, `dispose`), `APIResponse`; `BrowserContext::request()` sharing cookies
- [x] `Route::fetch()`, `Route::fulfill(['response' => ...])`

## Milestone 3 — targets

- [x] Web workers: `Worker` (`evaluate`, `evaluateHandle`, `url`), page `worker` event, `workers()`
- [x] Service workers: `serviceworker` event, `serviceWorkers()`, `serviceWorkers: 'block'` option
- [x] WebSockets: `WebSocket` events (`framesent`, `framereceived`, `close`, `socketerror`), `routeWebSocket` + `WebSocketRoute`
- [x] Out-of-process iframes (site isolation on)
- [x] Background pages / extensions are N/A for headless shell — `backgroundPages()` returns []

## Milestone 4 — tooling APIs

- [x] HAR: `recordHar` context option, `routeFromHAR` (page and context), `update` mode
- [x] `Clock` (`install`, `fastForward`, `pauseAt`, `resume`, `runFor`, `setFixedTime`, `setSystemTime`)
- [x] `Coverage` (JS and CSS)
- [x] `Browser::startTracing()` / `stopTracing()` (Chromium performance traces)
- [x] `Accessibility::snapshot()` (deprecated in Playwright but still part of the API)

## Milestone 5 — connecting

- [x] `BrowserType::connectOverCDP()` (WebSocket client, blocking and Swoole)
- [x] `BrowserType::connect()` to a Playwright server — not possible (Playwright's own protocol); throws with guidance

## Milestone 6 — recording

- [x] Video: `recordVideo` context option, `Page::video()`, `Video` (`path`, `saveAs`, `delete`) — screencast + ffmpeg
- [x] Tracing: `Tracing` (`start`, `startChunk`, `stop`, `stopChunk`, `group`, `groupEnd`) producing a trace.zip
      that opens in Playwright's Trace Viewer (verified in CI with the real viewer)

## Milestone 7 — 1.0.0

- [x] Every API above covered by e2e tests in both modes; CI matrix PHP 8.1 – 8.6 × NTS/ZTS green
- [x] CI also installs via PECL package and via PIE (path repository)
- [x] Swoole HTTP server example tested in CI
- [x] IDE stubs (`stubs/native_playwright.php`, generated and checked in CI); separate `nguyenthuan2412/native-playwright-stubs` package still to publish
- [x] Docs complete (EN + VI), API reference (`docs/API.md`)
- [ ] Merge to `main`, tag `v1.0.0`

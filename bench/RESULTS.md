# Benchmark results

Native Playwright 1.0 (`c-extension` after 1.0.0) vs Playwright 1.65.2 for Node, same `chrome-headless-shell` 158 binary.
GitHub Codespace: 2 vCPU AMD EPYC 7763, Linux x86_64, PHP 8.4 NTS (no Xdebug), Node 22.
Each scenario is run 3 rounds; the table shows the median time per operation. Reproduce with:

```bash
npm i --prefix bench @playwright/test
NATIVE_PLAYWRIGHT_CHROME=/path/to/chrome-headless-shell bench/run-suite.sh
```

Times that are multiples of 16.7 ms are bound to Chromium's frame rate (auto-waiting checks that an element is
stable across two animation frames, exactly like Playwright), so both libraries take the same time there.

## Memory (5 contexts, 5 pages)

| | Native Playwright | Playwright (Node) |
|---|---:|---:|
| Driver (PSS) | **20.6 MB** (whole PHP process) | 116–122 MB |
| Chromium (PSS) | **206 MB** (9 processes) | 220 MB (12 processes) |
| **Total** | **~227 MB** | ~338 MB |

## Latency per feature

| Scenario | Native Playwright (ms) | Playwright Node (ms) | Ratio |
|---|---:|---:|---:|
| launch + close | 123 | 122 | 1.00× slower |
| newContext + close | 2.15 | 4.67 | **2.17× faster** |
| newPage + close | 34.74 | 40.01 | **1.15× faster** |
| goto (local http) | 10.31 | 13.21 | **1.28× faster** |
| reload | 10.70 | 14.86 | **1.39× faster** |
| setContent | 6.76 | 9.19 | **1.36× faster** |
| evaluate 1+1 | 0.270 | 0.612 | **2.27× faster** |
| evaluate with object arg | 0.334 | 0.875 | **2.62× faster** |
| evaluateHandle + dispose | 0.338 | 1.17 | **3.46× faster** |
| exposeFunction call from page | 0.642 | 1.37 | **2.13× faster** |
| waitForFunction (already true) | 0.316 | 1.37 | **4.32× faster** |
| locator.count | 0.333 | 0.898 | **2.70× faster** |
| locator.textContent | 0.299 | 0.871 | **2.91× faster** |
| locator.getAttribute | 0.349 | 0.869 | **2.49× faster** |
| locator.innerText | 0.322 | 0.884 | **2.74× faster** |
| locator.isVisible | 0.304 | 0.787 | **2.59× faster** |
| getByRole(name).textContent | 0.343 | 0.951 | **2.77× faster** |
| filter(hasText).nth.textContent | 0.328 | 0.926 | **2.83× faster** |
| allTextContents (5) | 0.306 | 1.49 | **4.87× faster** |
| evalOnSelectorAll | 2.47 | 1.39 | 1.77× slower |
| frameLocator.textContent | 0.942 | 3.52 | **3.73× faster** |
| ariaSnapshot | 0.567 | 3.86 | **6.81× faster** |
| click | 33.33 | 33.42 | **1.00× faster** |
| dblclick | 33.33 | 33.34 | **1.00× faster** |
| hover | 50.00 | 50.00 | **1.00× faster** |
| fill | 1.35 | 3.81 | **2.82× faster** |
| pressSequentially (10 chars) | 10.14 | 14.09 | **1.39× faster** |
| press Enter | 1.15 | 3.81 | **3.32× faster** |
| check / uncheck | 33.33 | 33.43 | **1.00× faster** |
| selectOption | 0.734 | 3.21 | **4.38× faster** |
| setInputFiles (buffer) | 1.20 | 4.11 | **3.42× faster** |
| focus | 0.302 | 3.00 | **9.95× faster** |
| dragTo | 66.66 | 99.99 | **1.50× faster** |
| keyboard.type (10 chars) | 5.60 | 6.53 | **1.17× faster** |
| mouse.click (x, y) | 0.591 | 0.856 | **1.45× faster** |
| expect toHaveText | 0.345 | 1.13 | **3.26× faster** |
| expect toBeVisible | 0.320 | 1.03 | **3.23× faster** |
| expect toHaveCount | 0.306 | 1.00 | **3.27× faster** |
| expect page toHaveTitle | 0.480 | 1.22 | **2.55× faster** |
| route.fulfill (fetch from page) | 1.76 | 2.72 | **1.54× faster** |
| route.continue (fetch from page) | 2.85 | 3.89 | **1.36× faster** |
| fetch without routes (baseline) | 1.95 | 2.47 | **1.27× faster** |
| expectResponse around fetch | 1.90 | 2.82 | **1.48× faster** |
| APIRequestContext.get | 0.234 | 0.975 | **4.16× faster** |
| addCookies + cookies | 0.431 | 0.868 | **2.01× faster** |
| storageState | 1.20 | 1.28 | **1.07× faster** |
| screenshot png (viewport) | 49.97 | 33.33 | 1.50× slower |
| screenshot jpeg (viewport) | 33.63 | 33.30 | 1.01× slower |
| screenshot fullPage | 49.99 | 33.40 | 1.50× slower |
| element screenshot | 66.66 | 66.64 | 1.00× slower |
| pdf | 3.47 | 4.40 | **1.27× faster** |
| console event | 0.396 | 1.11 | **2.81× faster** |
| dialog accept | 0.629 | 1.36 | **2.17× faster** |
| popup (open + close) | 49.95 | 71.56 | **1.43× faster** |
| download | 33.33 | 34.24 | **1.03× faster** |
| clock install + runFor | 40.77 | 60.66 | **1.49× faster** |
| tracing: 10 actions -> trace.zip | 396 | 471 | **1.19× faster** |
| recordHar: 5 requests | 113 | 74.23 | 1.52× slower |
| routeFromHAR: replay 5 requests | 59.29 | 74.70 | **1.26× faster** |
| coverage: JS start/goto/stop | 111 | 459 | **4.14× faster** |
| CDPSession send | 0.269 | 0.479 | **1.78× faster** |

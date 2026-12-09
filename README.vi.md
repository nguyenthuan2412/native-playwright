# Native Playwright

[![CI](https://github.com/nguyenthuan2412/native-playwright/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/nguyenthuan2412/native-playwright/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/nguyenthuan2412/native-playwright)](https://github.com/nguyenthuan2412/native-playwright/releases)
[![Packagist](https://img.shields.io/packagist/v/nguyenthuan2412/native-playwright)](https://packagist.org/packages/nguyenthuan2412/native-playwright)
![PHP](https://img.shields.io/badge/php-8.1%20%E2%80%93%208.6-777bb4)
[![License](https://img.shields.io/badge/license-Apache--2.0-blue)](LICENSE)

[English](README.md) | **Tiếng Việt**

**Tự động hoá trình duyệt cho PHP với API của Playwright: không cần Node.js, chạy được trong Swoole coroutine.**

Native Playwright là một PHP extension native. Phần quản lý process trình duyệt và pipe viết bằng C; phần API Playwright viết bằng PHP và được nhúng sẵn trong extension, giống cách Swoole đóng gói thư viện của nó. Extension điều khiển Chromium trực tiếp qua Chrome DevTools Protocol (CDP), không cần process trung gian nào.

- **Đầy đủ API Playwright cho Chromium**: `Locator`, `getByRole`, auto-wait, `route`, assertion `expect()`, test API, tracing cho Trace Viewer, video, HAR, `clock`, chặn WebSocket… giống Playwright, nên dễ chuyển code sang.
- **Không Node.js**: không có process driver, chỉ còn PHP và Chromium.
- **Nhẹ và nhanh**: driver chiếm khoảng 21 MB, so với ~120 MB của Playwright Node; tổng RAM ít hơn khoảng 33%, phần lớn lệnh nhanh hơn 2–4 lần (xem [bench/RESULTS.md](bench/RESULTS.md)).
- **Hỗ trợ Swoole**: tự nhận biết coroutine, cho phép nhiều page chạy song song trên một worker mà không chặn event loop.
- **Yêu cầu**: PHP 8.1 – 8.6, NTS hoặc ZTS, Linux hoặc macOS. Không cần thư viện nào khác.

---

## Mục lục

1. [Cài đặt](#1-cài-đặt)
2. [Bắt đầu nhanh](#2-bắt-đầu-nhanh)
3. [Khái niệm cơ bản](#3-khái-niệm-cơ-bản)
4. [Hướng dẫn sử dụng](#4-hướng-dẫn-sử-dụng)
5. [Dùng với Swoole](#5-dùng-với-swoole)
6. [Chuyển code từ Playwright (JS)](#6-chuyển-code-từ-playwright-js)
7. [Hiệu năng](#7-hiệu-năng)
8. [Kiến trúc](#8-kiến-trúc)
9. [Giới hạn hiện tại](#9-giới-hạn-hiện-tại)
10. [Xử lý sự cố](#10-xử-lý-sự-cố)
11. [Phát triển](#11-phát-triển)

---

## 1. Cài đặt

### Yêu cầu

| Thành phần | Phiên bản |
|---|---|
| PHP | 8.1 – 8.6; NTS hoặc ZTS |
| Chromium | `chrome-headless-shell` (khuyến nghị) hoặc Chromium / Google Chrome |
| Swoole | 5.1 hoặc 6.x (không bắt buộc, chỉ cần khi dùng coroutine) |
| Không bắt buộc | `ext-zip` (tracing, HAR `.zip`), `ext-gd` (`toHaveScreenshot`), `ext-pcntl` (đóng trình duyệt khi nhận tín hiệu), `ffmpeg` (quay video) |
| Công cụ build | Compiler C và `phpize` (Debian/Ubuntu: `build-essential` và gói `-dev` của PHP) |

### Cài bằng PIE (khuyến nghị)

[PIE](https://github.com/php/pie) là công cụ cài extension chính thức của PHP. Nó build extension đúng với phiên bản PHP đang dùng và tự bật trong `php.ini`:

```bash
pie install nguyenthuan2412/native-playwright
```

Sau đó cài Chrome: xem [Cài Chrome](#cài-chrome).

### Cài bằng PECL

Mỗi [GitHub release](https://github.com/nguyenthuan2412/native-playwright/releases) đều kèm một gói PECL:

```bash
curl -fsSLO https://github.com/nguyenthuan2412/native-playwright/releases/download/v1.0.2/native_playwright-1.0.2.tgz
pecl install ./native_playwright-1.0.2.tgz
echo "extension=native_playwright" > "$(php-config --ini-dir)/native_playwright.ini"
```

### Build từ source

Thư mục `ext/` là một cây source phpize chuẩn:

```bash
cd ext
phpize
./configure
make -j"$(nproc)"
sudo make install
```

Kiểm tra:

```bash
php --ri native_playwright
```

Extension chỉ phụ thuộc vào chính PHP (hai extension `json` và `spl`, luôn có sẵn).

### Cấu hình (php.ini)

| Thiết lập | Mặc định | Ý nghĩa |
|---|---|---|
| `native_playwright.enable_library` | `1` | Nạp phần API Playwright (PHP) nhúng sẵn. Nên để bật |
| `native_playwright.library_path` | trống | Nạp thư viện PHP từ thư mục này thay cho bản nhúng (dùng khi phát triển thư viện, không cần build lại extension) |

### Gợi ý code trong IDE

API nằm bên trong extension nên IDE cần file stub mới thấy được. Chép [stubs/native_playwright.php](stubs/native_playwright.php) (cũng được đính kèm trong mỗi [GitHub release](https://github.com/nguyenthuan2412/native-playwright/releases)) vào đâu đó trong project (file này không bao giờ được nạp khi chạy), hoặc khai báo cho công cụ của bạn:

- **PhpStorm / Intelephense (VS Code)**: để file trong project; cả hai tự index.
- **PHPStan**: `parameters: { stubFiles: [stubs/native_playwright.php] }`
- **Psalm**: `<stubs><file name="stubs/native_playwright.php"/></stubs>`

Tài liệu tham khảo API đầy đủ nằm ở [docs/API.md](docs/API.md) (tiếng Anh).

### Cài Chrome

PIE và PECL **chỉ cài extension**. Native Playwright còn cần một file chạy Chrome trên máy. Hãy cài theo một trong ba cách A, B, C bên dưới, tìm đường dẫn tới file đó, rồi truyền đường dẫn cho Native Playwright.

#### Cách A: Debian, hoặc Docker image dựa trên Debian (khuyến nghị)

```bash
sudo apt-get install -y chromium-headless-shell
```

Lệnh này cài `/usr/lib/chromium/chromium-headless-shell`. Native Playwright tự tìm thấy file này nên không cần cấu hình gì thêm. Chạy được trên cả x86_64 và arm64. Các image Docker `php:*` chính thức đều dựa trên Debian:

```dockerfile
FROM php:8.5-cli
RUN apt-get update && apt-get install -y --no-install-recommends chromium-headless-shell
```

#### Cách B: Chrome for Testing (Ubuntu, Linux x86_64 khác, macOS)

Google phát hành bản `chrome-headless-shell` tại <https://googlechromelabs.github.io/chrome-for-testing/>. Trong mục **Stable**, copy URL `chrome-headless-shell` đúng nền tảng của bạn (`linux64`, `mac-arm64` hoặc `mac-x64`), rồi tải về và giải nén:

```bash
cd /opt
sudo curl -fsSLO "<URL copy từ trang trên>"
sudo unzip -q chrome-headless-shell-linux64.zip      # mac: chrome-headless-shell-mac-arm64.zip
# file chạy: /opt/chrome-headless-shell-linux64/chrome-headless-shell
```

Nếu máy có Node.js, một lệnh sau làm việc tương tự và in đường dẫn ở dòng cuối:

```bash
npx @puppeteer/browsers install chrome-headless-shell@stable
```

Trên **Ubuntu**, trình duyệt cần thêm một số thư viện hệ thống (tên gói cho Ubuntu 24.04; trên 22.04 bỏ hậu tố `t64`):

```bash
sudo apt-get install -y libnss3 libnspr4 libatk1.0-0t64 libatk-bridge2.0-0t64 libcups2t64 libdrm2 \
  libxkbcommon0 libxcomposite1 libxdamage1 libxfixes3 libxrandr2 libgbm1 libasound2t64 \
  libatspi2.0-0t64 libpango-1.0-0 libcairo2 libxshmfence1 fonts-liberation
```

Để kiểm tra, chạy `ldd /đường/dẫn/chrome-headless-shell | grep "not found"`. Không in ra gì nghĩa là không thiếu thư viện nào.

Chrome for Testing không có bản cho Linux arm64. Trên arm64 hãy dùng cách A.

#### Cách C: Dùng Google Chrome hoặc Chromium có sẵn

Chrome hoặc Chromium bản thường cũng chạy được, nhưng tốn RAM gấp khoảng 3 lần `chrome-headless-shell` (xem [Hiệu năng](#7-hiệu-năng)).

#### Tìm đường dẫn

| Cài bằng | Cách tìm file chạy |
|---|---|
| `apt install chromium-headless-shell` | `/usr/lib/chromium/chromium-headless-shell` (hoặc `dpkg -L chromium-headless-shell`) |
| File zip Chrome for Testing | thư mục bạn đã giải nén vào, hoặc `find / -name chrome-headless-shell -type f 2>/dev/null` |
| `npx @puppeteer/browsers` | in ở dòng cuối của lệnh cài |
| Google Chrome trên Linux | `which google-chrome` |
| Google Chrome trên macOS | `/Applications/Google Chrome.app/Contents/MacOS/Google Chrome` |

Kiểm tra đường dẫn chạy được:

```bash
"/opt/chrome-headless-shell-linux64/chrome-headless-shell" --version
```

#### Truyền đường dẫn cho Native Playwright

Truyền khi launch:

```php
$browser = Playwright::chromium()->launch([
    'executablePath' => '/opt/chrome-headless-shell-linux64/chrome-headless-shell',
]);
```

Hoặc đặt một lần cho cả ứng dụng bằng biến môi trường:

```bash
export NATIVE_PLAYWRIGHT_CHROME=/opt/chrome-headless-shell-linux64/chrome-headless-shell
```

| PHP chạy ở đâu | Cách đặt biến |
|---|---|
| CLI / Swoole server | `export NATIVE_PLAYWRIGHT_CHROME=...` trước khi chạy PHP |
| PHP-FPM | `env[NATIVE_PLAYWRIGHT_CHROME] = /đường/dẫn/...` trong file cấu hình pool (ví dụ `www.conf`) |
| Docker | `ENV NATIVE_PLAYWRIGHT_CHROME=/đường/dẫn/...` trong Dockerfile |

Native Playwright chọn trình duyệt theo thứ tự:

1. Tuỳ chọn `executablePath` khi launch
2. Biến môi trường `NATIVE_PLAYWRIGHT_CHROME`
3. Lần lượt các vị trí sau (trình duyệt nằm ở đây thì không cần cấu hình gì):
   `/usr/lib/chromium/chromium-headless-shell`, `/usr/bin/chromium-headless-shell`, `/usr/bin/chrome-headless-shell`, `/opt/google/chrome-headless-shell/chrome-headless-shell`, `/usr/lib/chromium/chromium`, `/usr/bin/chromium`, `/usr/bin/chromium-browser`, `/usr/bin/google-chrome`, `/opt/google/chrome/chrome`, `/Applications/Google Chrome.app/Contents/MacOS/Google Chrome`, `/Applications/Chromium.app/Contents/MacOS/Chromium`

---

## 2. Bắt đầu nhanh

> Cần cả extension **và** một file chạy Chrome: xem [Cài Chrome](#cài-chrome).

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

## 3. Khái niệm cơ bản

| Đối tượng | Vai trò |
|---|---|
| `Playwright` | Điểm vào: `Playwright::chromium()` trả về một `BrowserType` |
| `Browser` | Một process Chromium |
| `BrowserContext` | Một phiên cách ly (cookie, storage, cache riêng). Tạo rất rẻ vì dùng chung process trình duyệt |
| `Page` | Một tab |
| `Frame` | Main frame hoặc iframe trong page |
| `Locator` | Cách tìm phần tử. Lazy, strict, tự chờ phần tử sẵn sàng |

Quy ước chung:

- **Tuỳ chọn** truyền dưới dạng mảng kết hợp, tên khoá giống Playwright: `['timeout' => 5000, 'waitUntil' => 'networkidle']`.
- **Thời gian** tính bằng mili giây. `timeout => 0` nghĩa là không giới hạn.
- **Pattern URL** có ba dạng: glob (`'**/api/*'`), regex PHP viết thành chuỗi (`'/\.png$/'`), hoặc `Closure(string $url): bool`.

---

## 4. Hướng dẫn sử dụng

Hướng dẫn sử dụng đầy đủ nằm ở **[docs/guide.vi.md](docs/guide.vi.md)**, mỗi mục một tính năng:

- [Khởi chạy trình duyệt](docs/guide.vi.md#1-khởi-chạy-trình-duyệt)
- [Context và tuỳ chọn giả lập](docs/guide.vi.md#2-context-và-tuỳ-chọn-giả-lập)
- [Điều hướng](docs/guide.vi.md#3-điều-hướng)
- [Tìm phần tử với Locator](docs/guide.vi.md#4-tìm-phần-tử-với-locator)
- [Thao tác](docs/guide.vi.md#5-thao-tác)
- [Đọc dữ liệu và chờ](docs/guide.vi.md#6-đọc-dữ-liệu-và-chờ)
- [Chạy JavaScript](docs/guide.vi.md#7-chạy-javascript)
- [Bàn phím, chuột, cảm ứng](docs/guide.vi.md#8-bàn-phím-chuột-cảm-ứng)
- [Iframe](docs/guide.vi.md#9-iframe)
- [Network: theo dõi và chặn request](docs/guide.vi.md#10-network-theo-dõi-và-chặn-request)
- [Sự kiện](docs/guide.vi.md#11-sự-kiện)
- [Dialog, popup, download, upload](docs/guide.vi.md#12-dialog-popup-download-upload)
- [Ảnh chụp màn hình và PDF](docs/guide.vi.md#13-ảnh-chụp-màn-hình-và-pdf)
- [Cookie và storage state](docs/guide.vi.md#14-cookie-và-storage-state)
- [Gọi PHP từ trang web](docs/guide.vi.md#15-gọi-php-từ-trang-web)
- [Timeout và xử lý lỗi](docs/guide.vi.md#16-timeout-và-xử-lý-lỗi)
- [Gọi CDP trực tiếp](docs/guide.vi.md#17-gọi-cdp-trực-tiếp)
- [Assertion với expect()](docs/guide.vi.md#18-assertion-với-expect)
- [Test API (APIRequestContext)](docs/guide.vi.md#19-test-api-apirequestcontext)
- [Tracing (Trace Viewer của Playwright)](docs/guide.vi.md#20-tracing-trace-viewer-của-playwright)
- [Quay video](docs/guide.vi.md#21-quay-video)
- [HAR: ghi lại và phát lại](docs/guide.vi.md#22-har-ghi-lại-và-phát-lại)
- [Giả lập thời gian (clock)](docs/guide.vi.md#23-giả-lập-thời-gian-clock)
- [WebSocket](docs/guide.vi.md#24-websocket)
- [Worker và service worker](docs/guide.vi.md#25-worker-và-service-worker)
- [Lớp phủ: locator handler](docs/guide.vi.md#26-lớp-phủ-locator-handler)
- [Coverage, accessibility, hiệu năng](docs/guide.vi.md#27-coverage-accessibility-hiệu-năng)
- [Kết nối tới Chrome đang chạy (connectOverCDP)](docs/guide.vi.md#28-kết-nối-tới-chrome-đang-chạy-connectovercdp)

Mọi method public được liệt kê trong [API reference](docs/API.md).

---

## 5. Dùng với Swoole

Native Playwright tự nhận biết khi `launch()` được gọi trong coroutine. Lúc đó transport dùng chính reactor của Swoole:

- Mỗi lệnh chỉ dừng coroutine đang gọi, **không chặn worker**.
- Nhiều coroutine dùng chung một trình duyệt, chạy song song trên các page/context khác nhau.
- Handler sự kiện (`route`, `dialog`, `console`…) chạy trong coroutine riêng.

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
                $page = $browser->newPage();          // context riêng cho mỗi tác vụ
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

### Trong Swoole HTTP Server

Xem ví dụ đầy đủ ở [examples/swoole-server.php](examples/swoole-server.php).

```php
$server->on('workerStart', function () use (&$browser) {
    $browser = Playwright::chromium()->launch();      // một trình duyệt cho mỗi worker
});

$server->on('request', function ($req, $res) use (&$browser) {
    $context = $browser->newContext();                // cách ly cho mỗi request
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

Mọi thao tác phải chờ chỉ tạm dừng coroutine hiện tại: các thao tác tự chờ, việc thử lại của `expect()`, `Expect::poll()`, `waitForTimeout()`, request của `APIRequestContext` (HTTP client của Swoole) và `connectOverCDP()`.

**Nguyên tắc:**

1. **Launch trong `workerStart`**, không launch trước khi fork. Mỗi process phải có trình duyệt riêng.
2. **Mỗi request dùng một context riêng**, rồi đóng nó trong `finally`. Context rẻ hơn rất nhiều so với một trình duyệt mới.
3. Không chia sẻ `Browser` giữa các process.
4. Muốn ép chế độ transport, dùng `launch(['swoole' => true|false])`.

---

## 6. Chuyển code từ Playwright (JS)

| Playwright (JS) | Native Playwright (PHP) |
|---|---|
| `const browser = await chromium.launch()` | `$browser = Playwright::chromium()->launch()` |
| `await page.goto(url, { waitUntil: 'networkidle' })` | `$page->goto($url, ['waitUntil' => 'networkidle'])` |
| `page.getByRole('button', { name: 'OK' })` | `$page->getByRole('button', ['name' => 'OK'])` |
| `await locator.click()` | `$locator->click()` |
| `page.keyboard.press('Enter')` | `$page->keyboard->press('Enter')` |
| `page.on('console', m => ...)` | `$page->on('console', fn($m) => ...)` |
| `const [popup] = await Promise.all([page.waitForEvent('popup'), click()])` | `$popup = $page->expectPopup(fn() => ...)` |
| `const resp = await page.waitForResponse('**/api')` (kèm thao tác) | `$resp = $page->expectResponse('**/api', fn() => ...)` |
| `await route.fulfill({ json })` | `$route->fulfill(['json' => ...])` |
| `await page.$eval(sel, fn)` | `$page->evalOnSelector($sel, $fn)` |
| `await page.$$eval(sel, fn)` | `$page->evalOnSelectorAll($sel, $fn)` |
| `devices['iPhone 13']` | `Playwright::devices('iPhone 13')` |
| Regex `/abc/i` | Chuỗi `'/abc/i'` |
| `await expect(locator).toHaveText('x')` | `expect($locator)->toHaveText('x')` |
| `expect(x).not.toBe(y)` | `expect($x)->not()->toBe($y)` |
| `const api = await request.newContext()` | `$api = Playwright::request()->newContext()` |

Mọi lời gọi đều đồng bộ, không có `await`. Trong Swoole, việc "chờ" chỉ dừng coroutine hiện tại.

---

## 7. Hiệu năng

Đo trên Linux x86_64 (GitHub Codespace, 2 vCPU, PHP 8.4, chrome-headless-shell 158), so với Playwright 1.65 cho Node, dùng chung một binary Chromium. Bảng đầy đủ theo từng tính năng (61 kịch bản: điều hướng, locator, mọi thao tác, assertion, network, chụp màn hình, tracing, HAR, clock…) nằm ở [bench/RESULTS.md](bench/RESULTS.md); Native Playwright nhanh hơn hoặc bằng ở 54 kịch bản.

| Chỉ số | Native Playwright 1.0 | Playwright (Node) |
|---|---|---|
| Process driver | không có | 1 process Node |
| PSS của driver | **~21 MB** (toàn bộ process PHP) | ~116–122 MB |
| PSS của Chromium, 5 page / 5 context | **~206 MB** | ~220 MB |
| **Tổng RAM** | **~227 MB** | ~338 MB |
| `evaluate('1+1')` | **0.27 ms** | 0.61 ms |
| Đọc qua locator (`textContent`, `count`, `isVisible`…) | **~0.30 ms** | ~0.85 ms |
| `expect(...)->toHaveText()` (đạt) | **0.35 ms** | 1.13 ms |
| `fill` / `press` / `selectOption` | **1.4 / 1.2 / 0.7 ms** | 3.8 / 3.8 / 3.2 ms |
| `click`, `check`, `hover` | 33 / 33 / 50 ms (phụ thuộc frame, bằng Node) | 33 / 33 / 50 ms |
| `goto` (trang local) | **10.3 ms** | 13.2 ms |
| `APIRequestContext.get` | **0.23 ms** | 0.98 ms |
| Chụp PNG (viewport) | 50 ms | **33 ms** |

Chỗ Native Playwright chậm hơn: chụp PNG (thêm một frame), `evalOnSelectorAll` (phần tử phải chuyển từ isolated world sang trang qua thêm round trip: 2.5 so với 1.4 ms) và bước đóng context khi `recordHar`.

**Vì sao nhẹ hơn:**

- Không có process Node trung gian, dữ liệu chỉ serialize một lần.
- Dùng pipe thay cho WebSocket: không mở port, không handshake, không mask frame.
- Ưu tiên `chrome-headless-shell`. Chromium bản đầy đủ tốn ~856 MB cho 5 page, headless-shell chỉ ~257 MB.
- Cờ mặc định tiết kiệm RAM: `--in-process-gpu`, `--no-startup-window`, tắt site isolation, tắt các dịch vụ chạy nền; giữ zygote của Chrome để các renderer dùng chung bộ nhớ.
- Khởi tạo page bằng pipeline (khoảng 10 lệnh, 1 round trip). Một cú click cũng chỉ 1 round trip.
- Event không ai nghe bị bỏ ngay, request đã xong được giải phóng.

---

## 8. Kiến trúc

```
┌──────────────────── process PHP ────────────────────┐        ┌──────── Chromium ────────┐
│  code của bạn                                       │        │                          │
│     │                                               │  pipe  │  browser ── renderer(s)  │
│  native_playwright.so                               │ fd 3/4 │                          │
│   ├─ API Playwright (PHP, nhúng sẵn, autoload)      │◄──────►│  CDP                     │
│   ├─ Transport (blocking | Swoole)                  │ JSON\0 │                          │
│   └─ pipe.c (spawn, poll, cắt frame)                │        │  isolated world:         │
└─────────────────────────────────────────────────────┘        │  selector engine         │
                                                               └──────────────────────────┘
```

| Thành phần | Vai trò |
|---|---|
| [ext/pipe.c](ext/pipe.c) | C: `posix_spawn` Chromium, pipe fd 3/4 non-blocking, `poll`, cắt frame theo `\0` (class `NativePlaywright\Native\Pipe`) |
| [ext/native_playwright.c](ext/native_playwright.c) | Module, thiết lập ini, và autoloader compile các class PHP nhúng khi được dùng lần đầu |
| [ext/library.h](ext/library.h) | Mã nguồn PHP của `src/NativePlaywright/`, nhúng dưới dạng chuỗi (sinh bằng `make library`) |
| [src/NativePlaywright/Transport.php](src/NativePlaywright/Transport.php) | Ghép response với request, phát event. Reentrant: handler có thể gọi lệnh mới trong lúc một lệnh khác đang chờ |
| [src/NativePlaywright/BlockingTransport.php](src/NativePlaywright/BlockingTransport.php) | CLI/FPM: chờ bằng `poll()` trong Pipe native |
| [src/NativePlaywright/SwooleTransport.php](src/NativePlaywright/SwooleTransport.php) | Một coroutine đọc park trên fd (`System::waitEvent`); coroutine gọi lệnh park trên `Channel` |
| [src/NativePlaywright/Injected.php](src/NativePlaywright/Injected.php) | Selector engine (CSS, text, XPath, ARIA role, label…) và kiểm tra actionability. Chạy trong isolated world nên trang web không nhìn thấy |
| Browser / Page / Locator… | API công khai |

- **Auto-attach** với `waitForDebuggerOnStart`: emulation, init script, route và binding được áp dụng trước khi trang chạy dòng JS đầu tiên.
- Chỉ những class bạn dùng mới được compile (mỗi request một lần với PHP-FPM, mỗi process một lần với CLI và Swoole).
- Phần C chỉ dùng Zend API chuẩn, nên một bộ source build được trên PHP 8.1 – 8.6, cả NTS lẫn ZTS.

---

## 9. Giới hạn hiện tại

Native Playwright hướng tới đầy đủ API thư viện Playwright cho Chromium. Không bao gồm:

| Không bao gồm | Lý do / cách thay thế |
|---|---|
| Firefox, WebKit | Cần bản build trình duyệt và giao thức đã vá riêng của Playwright; chỉ hỗ trợ Chromium (Chrome, Edge và các trình duyệt nhân Chromium dùng được qua `channel` / `executablePath`) |
| `BrowserType::connect()` tới Playwright server | Giao thức đó do Node phục vụ; dùng `connectOverCDP()` |
| Electron, Android | Ngoài phạm vi |
| Playwright Test runner, codegen, UI mode, Inspector (`page.pause()` không làm gì) | Dùng PHPUnit hoặc Pest với `expect()`; mở trace bằng Trace Viewer |
| Component testing | Ngoài phạm vi |

Lưu ý: Native Playwright **mặc định tắt site isolation** để tiết kiệm RAM. Iframe khác origin vẫn hoạt động. Nếu bạn duyệt nội dung không tin cậy, hãy bật lại bằng `'siteIsolation' => true`.

---

## 10. Xử lý sự cố

| Triệu chứng | Nguyên nhân và cách xử lý |
|---|---|
| `Chromium not found` | Cài Chrome và truyền đường dẫn: xem [Cài Chrome](#cài-chrome) |
| `Class "NativePlaywright\\Playwright" not found` | Kiểm tra extension đã được nạp (`php --ri native_playwright`) và `native_playwright.enable_library` đang bật |
| Nạp extension báo sai phiên bản API | Cài lại bằng PIE/PECL cho đúng binary PHP đang chạy (`pie install` dùng `php` trong PATH) |
| Chromium thoát ngay khi chạy bằng root | Giữ `chromiumSandbox => false` (mặc định) |
| `strict mode violation` | Locator khớp nhiều phần tử; thu hẹp bằng `first()`, `nth()` hoặc `filter()` |
| `Timeout ... exceeded` kèm `element is not visible / not enabled / intercepts pointer events` | Dòng cuối của call log cho biết điều kiện nào chưa đạt |
| RAM cao | Dùng `chrome-headless-shell`, đóng context sau khi xong, tránh mở trình duyệt mới cho mỗi tác vụ |
| Segmentation fault lúc thoát khi dùng Swoole | Đang nạp Xdebug. Swoole không tương thích với Xdebug (crash ngay cả khi không có Native Playwright); chạy process Swoole với `-d xdebug.mode=off`, hoặc không nạp Xdebug |
| Treo trong Swoole server | Không launch trước khi fork; luôn launch trong `workerStart` |

---

## 11. Phát triển

```bash
make library           # nhúng src/NativePlaywright/*.php vào ext/library.h, tạo lại stubs/
make test TAG=8.1-zts  # build ext/ bằng phpize rồi chạy e2e trong image Docker php chính thức
make matrix            # như trên cho PHP 8.1 – 8.6, cả NTS lẫn ZTS
make package           # sinh lại ext/package.xml (PECL)
make shell TAG=8.4-cli # vào shell trong image test
```

Khi sửa phần PHP không cần build lại extension, chỉ cần trỏ tới thư mục source:

```bash
php -d native_playwright.library_path=$PWD/src/NativePlaywright your-script.php
```

Cấu trúc thư mục:

```
ext/                     extension (cây phpize, build-path cho PECL/PIE)
  native_playwright.c    module, ini, autoloader cho thư viện nhúng
  pipe.c                 process trình duyệt + pipe CDP
  library.h              sinh tự động: bản nhúng của src/NativePlaywright (make library)
src/NativePlaywright/    API Playwright, viết bằng PHP
stubs/                   stub cho IDE / phân tích tĩnh, được sinh tự động (make library)
docs/API.md              tài liệu API được sinh tự động (php tools/gen-api-docs.php)
tests/e2e.php            bộ test end-to-end (77 kịch bản, chạy cả blocking và trong coroutine Swoole)
tests/trace-viewer.sh    mở trace đã ghi bằng chính Trace Viewer của Playwright
tests/swoole-server.sh   gửi request đồng thời tới examples/swoole-server.php
tests/www/               trang HTML/PHP dùng cho test
tools/                   gen-library.php, gen-stubs.php, gen-api-docs.php, package-xml.php, test-matrix.sh
Dockerfile.test          image test: image php chính thức + chrome-headless-shell + ffmpeg + Swoole
bench/                   benchmark so với Playwright (Node): suite.php/.mjs + run-suite.sh, RESULTS.md
examples/                ví dụ cơ bản và Swoole HTTP server
```

Quy ước khi đóng góp:

- Viết logic mới bằng PHP trong `src/NativePlaywright/` (cú pháp PHP 8.1). Chỉ thêm C khi cần syscall.
- Chạy `make library` và `php tools/gen-api-docs.php`, rồi commit `ext/library.h`, `stubs/` và `docs/API.md` cùng với thay đổi trong `src/` (CI kiểm tra chúng có khớp nhau).
- Method public chỉ dùng nội bộ giữa các class thì đánh dấu `@internal`; chúng sẽ bị ẩn khỏi tài liệu API.
- Tính năng mới cần có kịch bản trong `tests/e2e.php`, và phải pass ở cả hai chế độ (blocking và Swoole).

### Phát hành

1. Tăng `PHP_NATIVE_PLAYWRIGHT_VERSION` trong `ext/php_native_playwright.h`, rồi chạy `make package`.
2. Commit rồi gắn tag: `git tag v1.0.2 && git push --tags`.
3. Workflow release sẽ build `native_playwright-<version>.tgz` (gói PECL) và đính kèm vào GitHub release. Packagist nhận tag mới để phục vụ PIE.

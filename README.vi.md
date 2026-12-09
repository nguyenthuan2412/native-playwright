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
   - [Khởi chạy trình duyệt](#41-khởi-chạy-trình-duyệt)
   - [Context và tuỳ chọn giả lập](#42-context-và-tuỳ-chọn-giả-lập)
   - [Điều hướng](#43-điều-hướng)
   - [Tìm phần tử với Locator](#44-tìm-phần-tử-với-locator)
   - [Thao tác](#45-thao-tác)
   - [Đọc dữ liệu và chờ](#46-đọc-dữ-liệu-và-chờ)
   - [Chạy JavaScript](#47-chạy-javascript)
   - [Bàn phím, chuột, cảm ứng](#48-bàn-phím-chuột-cảm-ứng)
   - [Iframe](#49-iframe)
   - [Network: theo dõi và chặn request](#410-network-theo-dõi-và-chặn-request)
   - [Sự kiện](#411-sự-kiện)
   - [Dialog, popup, download, upload](#412-dialog-popup-download-upload)
   - [Ảnh chụp màn hình và PDF](#413-ảnh-chụp-màn-hình-và-pdf)
   - [Cookie và storage state](#414-cookie-và-storage-state)
   - [Gọi PHP từ trang web](#415-gọi-php-từ-trang-web)
   - [Timeout và xử lý lỗi](#416-timeout-và-xử-lý-lỗi)
   - [Gọi CDP trực tiếp](#417-gọi-cdp-trực-tiếp)
   - [Assertion với expect()](#418-assertion-với-expect)
   - [Test API](#419-test-api-apirequestcontext)
   - [Tracing](#420-tracing-trace-viewer-của-playwright)
   - [Quay video](#421-quay-video)
   - [HAR: ghi lại và phát lại](#422-har-ghi-lại-và-phát-lại)
   - [Giả lập thời gian](#423-giả-lập-thời-gian-clock)
   - [WebSocket](#424-websocket)
   - [Worker và service worker](#425-worker-và-service-worker)
   - [Lớp phủ: locator handler](#426-lớp-phủ-locator-handler)
   - [Coverage, accessibility, hiệu năng](#427-coverage-accessibility-hiệu-năng)
   - [Kết nối tới Chrome đang chạy](#428-kết-nối-tới-chrome-đang-chạy-connectovercdp)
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

### 4.1 Khởi chạy trình duyệt

```php
$browser = Playwright::chromium()->launch([
    'executablePath' => '/usr/lib/chromium/chromium-headless-shell',
    'args'           => ['--lang=vi-VN'],   // thêm cờ cho Chromium
    'timeout'        => 30000,
    'slowMo'         => 0,                  // ms nghỉ sau mỗi thao tác (để debug)
    'downloadsPath'  => '/tmp/downloads',
    'proxy'          => ['server' => 'http://proxy:3128', 'bypass' => 'localhost'],
]);

echo $browser->version();          // "156.0.8078.79"
$browser->close();
```

| Tuỳ chọn | Mặc định | Mô tả |
|---|---|---|
| `executablePath` | tự tìm | Đường dẫn tới Chromium |
| `args` | `[]` | Cờ bổ sung cho Chromium |
| `ignoreDefaultArgs` | `false` | `true` để bỏ toàn bộ cờ mặc định, hoặc mảng các cờ cần bỏ |
| `headless` | `true` | `false` chỉ có tác dụng với Chromium bản đầy đủ |
| `chromiumSandbox` | `false` | Bật sandbox của Chromium |
| `siteIsolation` | `false` | Bật site isolation (xem [Giới hạn](#9-giới-hạn-hiện-tại)) |
| `swoole` | tự nhận biết | Ép dùng (hoặc không dùng) transport Swoole |
| `channel` | không | `chrome`, `chrome-beta`, `msedge`…: dùng trình duyệt đã cài đó |
| `env` | kế thừa | Biến môi trường cho trình duyệt (thay thế toàn bộ môi trường) |
| `handleSIGINT` / `handleSIGTERM` / `handleSIGHUP` | `true` | Đóng trình duyệt khi PHP nhận tín hiệu (cần `ext-pcntl`) |
| `tracesDir` | không | Ghi tạm tài nguyên trace ra thư mục này thay vì giữ trong RAM |

Profile lưu lâu dài (giữ đăng nhập giữa các lần chạy):

```php
$context = Playwright::chromium()->launchPersistentContext('/data/profile', ['locale' => 'vi-VN']);
$page = $context->newPage();
// ...
$context->close();   // đóng cả trình duyệt
```

### 4.2 Context và tuỳ chọn giả lập

```php
$context = $browser->newContext([
    'baseURL'          => 'https://shop.example.com',
    'viewport'         => ['width' => 1366, 'height' => 768],   // null = không ép kích thước
    'deviceScaleFactor'=> 2,
    'userAgent'        => 'MyBot/1.0',
    'locale'           => 'vi-VN',
    'timezoneId'       => 'Asia/Ho_Chi_Minh',
    'geolocation'      => ['latitude' => 10.77, 'longitude' => 106.70],
    'permissions'      => ['geolocation', 'notifications'],
    'colorScheme'      => 'dark',
    'extraHTTPHeaders' => ['X-Request-Source' => 'Native Playwright'],
    'httpCredentials'  => ['username' => 'admin', 'password' => 'secret'],
    'ignoreHTTPSErrors'=> true,
    'javaScriptEnabled'=> true,
    'offline'          => false,
    'storageState'     => 'auth.json',   // nạp cookie + localStorage đã lưu
]);

$page = $context->newPage();
$page->goto('/cart');   // tương đương https://shop.example.com/cart
```

Giả lập thiết bị:

```php
$page = $browser->newPage(Playwright::devices('iPhone 13'));
```

Các thiết bị có sẵn: `iPhone 15`, `iPhone 13`, `iPhone SE`, `iPad Pro 11`, `Pixel 7`, `Galaxy S9+`, `Desktop Chrome`, `Desktop Chrome HiDPI`.

`$browser->newPage($options)` tạo một context riêng cho page đó. Đóng page thì context cũng đóng theo.

Thay đổi khi context đang chạy:

```php
$context->setGeolocation(['latitude' => 21.03, 'longitude' => 105.85]);
$context->setOffline(true);
$context->setExtraHTTPHeaders(['Authorization' => 'Bearer ...']);
$context->grantPermissions(['clipboard-read'], ['origin' => 'https://app.example.com']);
$context->clearPermissions();

$page->setViewportSize(['width' => 800, 'height' => 600]);
$page->emulateMedia(['media' => 'print', 'colorScheme' => 'light']);
```

### 4.3 Điều hướng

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

// Chờ điều hướng do một thao tác gây ra
$page->expectNavigation(fn() => $page->getByText('Đăng nhập')->click());

$page->url();
$page->title();
$page->content();                 // HTML hiện tại
$page->setContent('<h1>Hello</h1>');
```

`goto()` ném `NativePlaywright\Exception` nếu điều hướng thất bại (ví dụ `net::ERR_NAME_NOT_RESOLVED`). Nó trả về `null` khi chỉ điều hướng trong cùng tài liệu (đổi hash).

### 4.4 Tìm phần tử với Locator

Nên ưu tiên các locator bám theo cách người dùng nhìn thấy trang:

```php
$page->getByRole('button', ['name' => 'Gửi']);
$page->getByRole('heading', ['level' => 1]);
$page->getByRole('checkbox', ['checked' => true]);
$page->getByText('Xin chào');                    // chứa chuỗi, không phân biệt hoa thường
$page->getByText('Xin chào', ['exact' => true]); // khớp chính xác
$page->getByText('/^Tổng: \d+/');               // regex
$page->getByLabel('Email');
$page->getByPlaceholder('Tìm kiếm');
$page->getByAltText('Logo');
$page->getByTitle('Đóng');
$page->getByTestId('submit-btn');                // data-testid; đổi tên bằng Playwright::setTestIdAttribute()
```

Selector CSS / XPath và cú pháp mở rộng của Playwright:

```php
$page->locator('#cart .item');                  // CSS, xuyên được shadow DOM
$page->locator('xpath=//table/tr[2]');
$page->locator('//button');                     // tự nhận là XPath
$page->locator('text=Đăng xuất');
$page->locator('li:has-text("Táo")');
$page->locator('button:visible');
$page->locator('.list >> li >> nth=2');         // nối chuỗi
```

Lọc, nối và chọn theo vị trí:

```php
$rows = $page->locator('tr');

$rows->filter(['hasText' => 'Đã thanh toán']);
$rows->filter(['hasNotText' => 'Huỷ']);
$rows->filter(['has' => $page->getByRole('button', ['name' => 'Sửa'])]);
$rows->filter(['visible' => true]);

$rows->first();
$rows->last();
$rows->nth(3);
$rows->count();
foreach ($rows->all() as $row) { /* ... */ }

$page->locator('.card')->getByRole('link');     // tìm bên trong
$page->getByRole('button')->and($page->getByTitle('Lưu'));
$page->getByText('Đăng nhập')->or($page->getByText('Login'));
```

**Strict mode:** mọi thao tác trên một locator khớp nhiều hơn một phần tử sẽ báo lỗi `strict mode violation`, kèm danh sách các phần tử khớp. Dùng `first()`, `nth()` hoặc `filter()` để thu hẹp lại.

### 4.5 Thao tác

Trước mỗi thao tác, Native Playwright tự chờ phần tử **xuất hiện, hiển thị, đứng yên (không còn animation), được bật, không bị phần tử khác che**. Phần tử nằm ngoài màn hình sẽ được tự cuộn tới. Không cần tự viết `sleep`.

```php
$page->getByRole('button', ['name' => 'Mua']) ->click();
$page->getByText('Ảnh')                      ->dblclick();
$page->getByLabel('Họ tên')                  ->fill('Nguyễn Văn A');
$page->getByLabel('Họ tên')                  ->clear();
$page->getByLabel('Mã OTP')                  ->pressSequentially('123456', ['delay' => 50]);
$page->getByLabel('Tìm kiếm')                ->press('Enter');
$page->getByLabel('Đồng ý')                  ->check();
$page->getByLabel('Nhận tin')                ->setChecked(false);
$page->getByLabel('Tỉnh')                    ->selectOption('Hà Nội');          // theo value hoặc label
$page->locator('select[multiple]')           ->selectOption(['a', 'b']);
$page->locator('select')                     ->selectOption(['index' => 2]);
$page->locator('.menu')                      ->hover();
$page->locator('#item')                      ->dragTo($page->locator('#trash'));
$page->locator('input')                      ->focus();
$page->locator('.box')                       ->dispatchEvent('click');
$page->locator('button')                     ->tap();                            // cần hasTouch
```

Tuỳ chọn cho các thao tác chuột:

```php
$locator->click([
    'button'     => 'right',              // left | right | middle
    'clickCount' => 2,
    'delay'      => 100,                   // ms giữa nhấn và thả
    'position'   => ['x' => 5, 'y' => 5],  // so với góc trên trái của phần tử
    'modifiers'  => ['Shift', 'ControlOrMeta'],
    'force'      => true,                  // bỏ qua kiểm tra actionability
    'trial'      => true,                  // chỉ kiểm tra, không click thật
    'timeout'    => 5000,
]);
```

Page cũng có các hàm tắt nhận selector, tương tự Playwright: `$page->click('#ok')`, `$page->fill('#q', 'x')`, `$page->check(...)`…

### 4.6 Đọc dữ liệu và chờ

```php
$el = $page->locator('#total');

$el->textContent();       // ?string
$el->innerText();
$el->innerHTML();
$el->getAttribute('href');
$el->inputValue();        // input / textarea / select
$el->boundingBox();       // ['x','y','width','height'] hoặc null

$el->isVisible();         // không chờ
$el->isHidden();
$el->isEnabled();
$el->isChecked();
$el->isEditable();

$page->locator('li')->allTextContents();   // string[]
$page->locator('li')->allInnerTexts();

$page->locator('main')->ariaSnapshot();    // cây accessibility dạng YAML
```

Chờ một trạng thái cụ thể:

```php
$page->locator('.spinner')->waitFor(['state' => 'hidden']);    // attached | detached | visible | hidden
$page->locator('.result')->waitFor(['timeout' => 10000]);
$page->waitForSelector('#toast', ['state' => 'visible']);
$page->waitForFunction('() => window.appReady === true');
$page->waitForTimeout(500);     // chỉ nên dùng khi debug
```

### 4.7 Chạy JavaScript

```php
$page->evaluate('document.title');                                    // biểu thức
$page->evaluate('(a) => a.x + a.y', ['x' => 1, 'y' => 2]);           // hàm kèm tham số
$page->evaluate('async () => (await fetch("/api/me")).json()');      // Promise được tự await

$page->locator('#price')->evaluate('el => el.dataset.value');
$page->locator('li')->evaluateAll('(els, sep) => els.map(e => e.textContent).join(sep)', ', ');

$page->addInitScript('Object.defineProperty(navigator, "webdriver", { get: () => false })');
$page->addScriptTag(['url' => 'https://cdn.example.com/lib.js']);
$page->addStyleTag(['content' => '* { animation: none !important }']);
```

Giá trị trả về được chuyển thành kiểu PHP: object thành mảng kết hợp, `Date` thành chuỗi ISO, `NaN`/`Infinity` thành float. Những giá trị không serialize được (DOM node, `window`, hàm) trở thành `null`.

### 4.8 Bàn phím, chuột, cảm ứng

```php
$page->keyboard->type('Xin chào', ['delay' => 30]);
$page->keyboard->press('ControlOrMeta+A');     // Control trên Linux/Windows, Meta trên macOS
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

### 4.9 Iframe

```php
$frame = $page->frameLocator('iframe#payment');
$frame->getByLabel('Số thẻ')->fill('4111 1111 1111 1111');
$frame->getByRole('button', ['name' => 'Thanh toán'])->click();

// Iframe lồng nhau
$page->frameLocator('#outer')->frameLocator('#inner')->locator('button')->click();

// Truy cập trực tiếp đối tượng Frame
$page->frame('payment');                         // theo thuộc tính name
$page->frame(['url' => '**/checkout/*']);
$page->frames();
$page->mainFrame()->childFrames();
```

Iframe cùng origin và khác origin đều được hỗ trợ ở cấu hình mặc định.

### 4.10 Network: theo dõi và chặn request

Theo dõi:

```php
$page->on('request',  fn(NativePlaywright\Request $r)  => print("> {$r->method()} {$r->url()}\n"));
$page->on('response', fn(NativePlaywright\Response $r) => print("< {$r->status()} {$r->url()}\n"));
$page->on('requestfailed', fn($r) => print("x {$r->url()} {$r->failure()['errorText']}\n"));

$response = $page->expectResponse('**/api/orders*', fn() => $page->getByText('Tải đơn')->click());
$data = $response->json();
$response->request()->postDataJSON();
```

Chặn và sửa request (route):

```php
use NativePlaywright\Route;
use NativePlaywright\Request;

// Trả về dữ liệu giả
$page->route('**/api/user', fn(Route $route) => $route->fulfill([
    'status' => 200,
    'json'   => ['id' => 1, 'name' => 'Test'],
]));

// Chặn tài nguyên nặng
$page->route('/\.(png|jpe?g|gif|webp|woff2?)$/', fn(Route $route) => $route->abort());

// Sửa request trước khi gửi
$page->route('**/api/**', fn(Route $route, Request $req) => $route->continue([
    'headers' => array_merge($req->headers(), ['authorization' => 'Bearer xyz']),
]));

// Nhường cho handler đăng ký trước đó
$page->route('**/*', fn(Route $route) => $route->fallback());

// Chỉ áp dụng N lần
$page->route('**/flaky', fn(Route $r) => $r->abort('timedout'), ['times' => 1]);

// Áp dụng cho mọi page trong context
$context->route('**/analytics/**', fn(Route $r) => $r->abort());

$page->unroute('**/api/user');
$page->unrouteAll();
```

Handler đăng ký sau được ưu tiên. Handler của page chạy trước handler của context. Handler không xử lý request thì request đi tiếp ra mạng.

### 4.11 Sự kiện

```php
$page->on('console',   fn(NativePlaywright\ConsoleMessage $m) => print("[{$m->type()}] {$m->text()}\n"));
$page->on('pageerror', fn(NativePlaywright\JSError $e) => print("JS error: {$e->message()}\n"));
$page->on('close',     fn() => print("page closed\n"));
$page->once('load',    fn() => print("loaded\n"));
$page->off('console');
```

Chờ một sự kiện do một thao tác gây ra. Listener được đăng ký **trước** khi thao tác chạy, nên không bao giờ bị lỡ sự kiện:

```php
$msg = $page->expectConsoleMessage(fn() => $page->getByText('Log')->click());
$req = $page->expectRequest('**/track', fn() => $page->getByText('Mua')->click());
$err = $page->expectEvent('pageerror', fn() => $page->getByText('Lỗi')->click());

// Chờ sự kiện kèm điều kiện
$page->waitForEvent('console', fn($m) => str_contains($m->text(), 'ready'), 10000);
```

| Đối tượng | Sự kiện |
|---|---|
| Page | `console`, `pageerror`, `dialog`, `popup`, `download`, `filechooser`, `request`, `response`, `requestfinished`, `requestfailed`, `load`, `domcontentloaded`, `frameattached`, `framenavigated`, `framedetached`, `close`, `crash` |
| BrowserContext | `page`, `close`, `request`, `response`, `requestfinished`, `requestfailed`, `console`, `dialog`, `weberror` |
| Browser | `disconnected` |

### 4.12 Dialog, popup, download, upload

**Dialog** (`alert` / `confirm` / `prompt` / `beforeunload`): nếu không có handler, dialog tự bị dismiss, giống Playwright.

```php
$page->on('dialog', fn(NativePlaywright\Dialog $d) => $d->accept('giá trị cho prompt'));
$dialog = $page->expectDialog(fn() => $page->getByText('Xoá')->click());   // tự xử lý dialog
```

**Popup và tab mới:**

```php
$popup = $page->expectPopup(fn() => $page->getByText('Mở tab mới')->click());
$popup->waitForLoadState();
echo $popup->title();

$newPage = $context->expectPage(fn() => $page->evaluate('() => window.open("/help")'));
```

**Download:**

```php
$download = $page->expectDownload(fn() => $page->getByText('Xuất CSV')->click());
$download->suggestedFilename();      // "report.csv"
$download->saveAs('/data/report.csv');
$download->path();                   // file tạm, chờ tải xong
```

**Upload:**

```php
$page->getByLabel('Ảnh đại diện')->setInputFiles('/path/avatar.png');
$page->locator('input[type=file]')->setInputFiles(['/a.pdf', '/b.pdf']);
$page->locator('input[type=file]')->setInputFiles([
    'name' => 'data.csv', 'mimeType' => 'text/csv', 'buffer' => "a,b\n1,2",
]);

// Qua hộp thoại chọn file
$chooser = $page->expectFileChooser(fn() => $page->getByText('Tải lên')->click());
$chooser->setFiles('/path/file.txt');
```

### 4.13 Ảnh chụp màn hình và PDF

```php
$png = $page->screenshot();                                   // trả về bytes
$page->screenshot(['path' => 'full.png', 'fullPage' => true]);
$page->screenshot(['path' => 'shot.jpg', 'type' => 'jpeg', 'quality' => 80]);
$page->screenshot(['clip' => ['x' => 0, 'y' => 0, 'width' => 400, 'height' => 300]]);
$page->screenshot(['omitBackground' => true]);                // nền trong suốt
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

### 4.14 Cookie và storage state

```php
$context->cookies();                                      // tất cả
$context->cookies('https://example.com');                 // theo URL
$context->addCookies([
    ['name' => 'session', 'value' => 'abc', 'url' => 'https://example.com'],
    ['name' => 'lang', 'value' => 'vi', 'domain' => '.example.com', 'path' => '/', 'httpOnly' => true],
]);
$context->clearCookies(['name' => 'session']);
$context->clearCookies();
```

Đăng nhập một lần, dùng lại cho các lần sau:

```php
// Lần 1: đăng nhập rồi lưu trạng thái
$page->goto('/login');
$page->getByLabel('Email')->fill('me@example.com');
$page->getByLabel('Mật khẩu')->fill('...');
$page->getByRole('button', ['name' => 'Đăng nhập'])->click();
$page->waitForURL('**/dashboard');
$context->storageState(['path' => 'auth.json']);

// Các lần sau
$context = $browser->newContext(['storageState' => 'auth.json']);
```

### 4.15 Gọi PHP từ trang web

```php
$page->exposeFunction('sha256', fn(string $s) => hash('sha256', $s));
$page->evaluate('async () => await window.sha256("hello")');

$context->exposeBinding('whoAmI', fn(array $source) => $source['page']->url());
```

Hàm được đăng ký trước khi trang chạy, và vẫn còn sau mỗi lần điều hướng.

### 4.16 Timeout và xử lý lỗi

```php
$context->setDefaultTimeout(10000);              // cho mọi thao tác trong context
$context->setDefaultNavigationTimeout(20000);
$page->setDefaultTimeout(5000);                  // ghi đè ở mức page
$locator->click(['timeout' => 2000]);            // ghi đè cho một lệnh
```

```php
use NativePlaywright\Exception;
use NativePlaywright\TimeoutError;

try {
    $page->getByText('Không tồn tại')->click(['timeout' => 1000]);
} catch (TimeoutError $e) {
    // "locator.click: Timeout 1000ms exceeded.
    //  Call log:
    //    - waiting for internal:text="Không tồn tại"i"
} catch (Exception $e) {
    // Lỗi điều hướng, strict mode violation, page đã đóng, ...
}
```

`TimeoutError` kế thừa `NativePlaywright\Exception`, và `NativePlaywright\Exception` kế thừa `\RuntimeException`.

### 4.17 Gọi CDP trực tiếp

Dùng khi cần tính năng của Chrome mà API chưa bao phủ:

```php
$cdp = $page->newCDPSession();
$cdp->send('Performance.enable');
$metrics = $cdp->send('Performance.getMetrics');
$cdp->on('Network.webSocketFrameReceived', fn(array $p) => print($p['response']['payloadData']));

$browserCdp = $browser->newBrowserCDPSession();
```

### 4.18 Assertion với `expect()`

`expect()` hoạt động như của Playwright Test: các assertion tự thử lại cho tới khi đạt hoặc hết thời gian (mặc định 5 giây), nên không cần `sleep` trước khi kiểm tra.

```php
use function NativePlaywright\expect;

expect($page->getByRole('heading'))->toHaveText('Welcome');
expect($page->locator('.item'))->toHaveCount(3);
expect($page->getByLabel('Email'))->toHaveValue('/@example\.com$/');   // chuỗi "/regex/flags" là regex
expect($page->locator('#save'))->not()->toBeDisabled();
expect($page)->toHaveURL('/dashboard');                                 // tương đối theo baseURL
expect($page)->toHaveTitle('/Orders/');
expect($page->locator('nav'))->toMatchAriaSnapshot(<<<'YAML'
    - list:
      - listitem: Home
      - listitem: /Orders.*/
    YAML);
expect($page)->toHaveScreenshot('home.png', ['maxDiffPixelRatio' => 0.01]);   // cần ext-gd
```

| Đối tượng | Matcher |
|---|---|
| `Locator` | `toBeAttached`, `toBeVisible`, `toBeHidden`, `toBeEnabled`, `toBeDisabled`, `toBeChecked`, `toBeEditable`, `toBeEmpty`, `toBeFocused`, `toBeInViewport`, `toHaveText`, `toContainText`, `toHaveValue`, `toHaveValues`, `toHaveAttribute`, `toHaveClass`, `toContainClass`, `toHaveCSS`, `toHaveId`, `toHaveCount`, `toHaveJSProperty`, `toHaveRole`, `toHaveAccessibleName`, `toHaveAccessibleDescription`, `toHaveAccessibleErrorMessage`, `toMatchAriaSnapshot`, `toHaveScreenshot` |
| `Page` | `toHaveTitle`, `toHaveURL`, `toHaveScreenshot` |
| `APIResponse` | `toBeOK` |
| giá trị bất kỳ | `toBe`, `toEqual`, `toStrictEqual`, `toBeTruthy`, `toBeFalsy`, `toBeNull`, `toBeDefined`, `toBeUndefined`, `toBeNaN`, `toBeInstanceOf`, `toBeGreaterThan(OrEqual)`, `toBeLessThan(OrEqual)`, `toBeCloseTo`, `toContain`, `toContainEqual`, `toHaveLength`, `toHaveProperty`, `toMatch`, `toMatchObject`, `toThrow` |

```php
use NativePlaywright\Expect;

Expect::configure(['timeout' => 10_000]);                    // mặc định cho mọi assertion
expect($locator)->toBeVisible(['timeout' => 500]);           // riêng cho một lần gọi
Expect::soft($locator)->toHaveText('A');                     // gom lỗi thay vì throw…
$errors = Expect::softErrors();                              // …rồi đọc sau
Expect::poll(fn() => $api->get('/status')->json()['state'])->toBe('ready');   // thử lại một closure bất kỳ
```

Assertion sai sẽ throw `NativePlaywright\ExpectError` kèm giá trị mong đợi và giá trị nhận được, nên dùng được với PHPUnit, Pest hay script thường. Ảnh gốc của `toHaveScreenshot` được ghi ở lần chạy đầu (hoặc khi truyền `['update' => true]`).

### 4.19 Test API (`APIRequestContext`)

Gửi HTTP request không cần trang web, cookie được giữ trong một jar, hoặc dùng chung cookie với một browser context:

```php
$api = Playwright::request()->newContext([
    'baseURL' => 'https://api.example.com',
    'extraHTTPHeaders' => ['Authorization' => 'Bearer ' . $token],
]);
$res = $api->post('/orders', ['data' => ['sku' => 'A1', 'qty' => 2]]);   // mảng được gửi dạng JSON
expect($res)->toBeOK();
$order = $res->json();

$api->get('/search', ['params' => ['q' => 'shoes']]);
$api->post('/login', ['form' => ['user' => 'a', 'pass' => 'b']]);
$api->post('/upload', ['multipart' => ['file' => ['name' => 'a.txt', 'mimeType' => 'text/plain', 'buffer' => 'hello']]]);
$api->dispose();

$context->request()->get('/api/me');   // dùng và cập nhật cookie của context
```

Trong Swoole, request chạy bằng HTTP client của Swoole nên chỉ tạm dừng coroutine đang gọi.

### 4.20 Tracing (Trace Viewer của Playwright)

File trace mở được bằng chính Trace Viewer của Playwright: các thao tác, DOM snapshot trước và sau mỗi thao tác, ảnh chụp màn hình, network và console.

```php
$context->tracing()->start(['screenshots' => true, 'snapshots' => true]);
// ... các bước test ...
$context->tracing()->stop(['path' => 'trace.zip']);
```

Mở bằng `npx playwright show-trace trace.zip` hoặc kéo file vào [trace.playwright.dev](https://trace.playwright.dev). Dùng `startChunk()` / `stopChunk(['path' => ...])` để ghi mỗi test một file mà không phải khởi động lại, và `group('Login')` / `groupEnd()` để gom các bước. Ghi file zip cần `ext-zip`. Trace dài có thể ghi tạm ra đĩa bằng tuỳ chọn launch `tracesDir`.

### 4.21 Quay video

```php
$context = $browser->newContext(['recordVideo' => ['dir' => 'videos/', 'size' => ['width' => 800, 'height' => 450]]]);
$page = $context->newPage();
// ...
$page->close();                               // video hoàn chỉnh khi trang đã đóng
$page->video()->saveAs('videos/checkout.webm');
```

Video có định dạng WebM (VP8) giống Playwright. Cần **ffmpeg** để mã hoá (`apt-get install ffmpeg`, `brew install ffmpeg`), hoặc đặt `NATIVE_PLAYWRIGHT_FFMPEG=/đường/dẫn/ffmpeg`. Nếu không có ffmpeg dùng được, `newContext()` sẽ throw kèm hướng dẫn này.

### 4.22 HAR: ghi lại và phát lại

```php
// ghi mọi request của context vào file HAR (ghi khi đóng context)
$context = $browser->newContext(['recordHar' => ['path' => 'shop.har', 'urlFilter' => '**/api/**']]);
// ... sau đó phát lại khi không có mạng:
$context->routeFromHAR('shop.har', ['url' => '**/api/**', 'notFound' => 'fallback']);
// hoặc cập nhật HAR từ server thật:
$context->routeFromHAR('shop.har', ['update' => true]);
```

Đường dẫn `.zip` lưu body thành các file riêng, giống Playwright. `recordHar` còn nhận `content` (`embed`, `attach`, `omit`) và `mode` (`full`, `minimal`). `$page->routeFromHAR()` dùng cho từng trang.

### 4.23 Giả lập thời gian (`clock`)

```php
$page->clock()->install(['time' => '2025-01-01 09:00:00']);
$page->goto('/countdown');
$page->clock()->fastForward('05:00');           // 5 phút, mỗi timer đến hạn chạy một lần
$page->clock()->runFor(2000);                   // 2 giây, chạy mọi timer theo thứ tự
$page->clock()->pauseAt('2025-01-01 10:00:00');
$page->clock()->setFixedTime('2025-02-14');     // Date.now() đứng yên, timer vẫn chạy
```

Khoảng thời gian tính bằng mili giây hoặc dạng `"mm:ss"` / `"hh:mm:ss"`; mốc thời gian là `DateTimeInterface`, chuỗi ngày tháng hoặc epoch tính bằng mili giây.

### 4.24 WebSocket

Theo dõi các WebSocket do trang mở:

```php
$page->on('websocket', function (NativePlaywright\WebSocket $ws) {
    $ws->on('framesent', fn(array $f) => print("> {$f['payload']}\n"));
    $ws->on('framereceived', fn(array $f) => print("< {$f['payload']}\n"));
});
```

Giả lập hoặc chặn chúng bằng `routeWebSocket()`:

```php
$page->routeWebSocket('wss://example.com/live', function (NativePlaywright\WebSocketRoute $ws) {
    $ws->onMessage(fn(string $m) => $ws->send($m === 'ping' ? 'pong' : "echo: $m"));   // không cần server
});

$page->routeWebSocket('/live', function (NativePlaywright\WebSocketRoute $ws) {
    $server = $ws->connectToServer();                       // chuyển tiếp tới server thật…
    $ws->onMessage(fn(string $m) => $server->send(strtoupper($m)));   // …và sửa message
});
```

### 4.25 Worker và service worker

```php
$worker = $page->expectEvent('worker', fn() => $page->click('#start'));
echo $worker->url(), ' ', $worker->evaluate('() => self.name');

$sw = $context->expectEvent('serviceworker', fn() => $page->goto('/pwa'));
$context->serviceWorkers();          // các service worker đang chạy
```

Request do service worker gửi xuất hiện trên context (`$context->on('request', …)`) với `$request->serviceWorker()` khác null. Đặt `'serviceWorkers' => 'block'` trong tuỳ chọn context để tắt chúng.

### 4.26 Lớp phủ: locator handler

Tự đóng banner cookie hay popup đăng ký mỗi khi chúng cản một thao tác:

```php
$page->addLocatorHandler($page->getByRole('dialog', ['name' => 'Cookies']), function () use ($page) {
    $page->getByRole('button', ['name' => 'Accept'])->click();
});
```

Tuỳ chọn: `times` (chạy tối đa N lần), `noWaitAfter` (không chờ lớp phủ biến mất). Gỡ bằng `removeLocatorHandler()`.

### 4.27 Coverage, accessibility, hiệu năng

```php
$page->coverage()->startJSCoverage();
$page->goto('/');
$entries = $page->coverage()->stopJSCoverage();   // [['url', 'source', 'functions' => [...]], ...] (định dạng V8)

$tree = $page->accessibility()->snapshot();       // ['role' => 'WebArea', 'name' => ..., 'children' => [...]]
echo $page->locator('main')->ariaSnapshot();      // YAML, đúng định dạng toMatchAriaSnapshot() nhận

$browser->startTracing($page, ['path' => 'perf.json', 'screenshots' => true]);   // performance trace của Chrome
$page->goto('/');
$browser->stopTracing();                          // mở perf.json trong Chrome DevTools > Performance
```

### 4.28 Kết nối tới Chrome đang chạy (`connectOverCDP`)

```php
// chrome --remote-debugging-port=9222
$browser = Playwright::chromium()->connectOverCDP('http://127.0.0.1:9222');
$context = $browser->contexts()[0];        // profile có sẵn cùng các tab đang mở
$page = $context->pages()[0] ?? $context->newPage();
$browser->close();                         // chỉ ngắt kết nối; Chrome vẫn chạy
```

Cũng nhận endpoint `ws://…/devtools/browser/…` và `wss://` (dịch vụ trình duyệt từ xa), với `headers` để xác thực. `BrowserType::connect()` (giao thức server riêng của Playwright) không được hỗ trợ vì nó cần Node.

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

# Native Playwright: Hướng dẫn sử dụng

[English](guide.md) | **Tiếng Việt**

Quay lại [README](../README.vi.md) · Danh sách đầy đủ các method: [API reference](API.md)

## Mục lục

1. [Khởi chạy trình duyệt](#1-khởi-chạy-trình-duyệt)
2. [Context và tuỳ chọn giả lập](#2-context-và-tuỳ-chọn-giả-lập)
3. [Điều hướng](#3-điều-hướng)
4. [Tìm phần tử với Locator](#4-tìm-phần-tử-với-locator)
5. [Thao tác](#5-thao-tác)
6. [Đọc dữ liệu và chờ](#6-đọc-dữ-liệu-và-chờ)
7. [Chạy JavaScript](#7-chạy-javascript)
8. [Bàn phím, chuột, cảm ứng](#8-bàn-phím-chuột-cảm-ứng)
9. [Iframe](#9-iframe)
10. [Network: theo dõi và chặn request](#10-network-theo-dõi-và-chặn-request)
11. [Sự kiện](#11-sự-kiện)
12. [Dialog, popup, download, upload](#12-dialog-popup-download-upload)
13. [Ảnh chụp màn hình và PDF](#13-ảnh-chụp-màn-hình-và-pdf)
14. [Cookie và storage state](#14-cookie-và-storage-state)
15. [Gọi PHP từ trang web](#15-gọi-php-từ-trang-web)
16. [Timeout và xử lý lỗi](#16-timeout-và-xử-lý-lỗi)
17. [Gọi CDP trực tiếp](#17-gọi-cdp-trực-tiếp)
18. [Assertion với expect()](#18-assertion-với-expect)
19. [Test API (APIRequestContext)](#19-test-api-apirequestcontext)
20. [Tracing (Trace Viewer của Playwright)](#20-tracing-trace-viewer-của-playwright)
21. [Quay video](#21-quay-video)
22. [HAR: ghi lại và phát lại](#22-har-ghi-lại-và-phát-lại)
23. [Giả lập thời gian (clock)](#23-giả-lập-thời-gian-clock)
24. [WebSocket](#24-websocket)
25. [Worker và service worker](#25-worker-và-service-worker)
26. [Lớp phủ: locator handler](#26-lớp-phủ-locator-handler)
27. [Coverage, accessibility, hiệu năng](#27-coverage-accessibility-hiệu-năng)
28. [Kết nối tới Chrome đang chạy (connectOverCDP)](#28-kết-nối-tới-chrome-đang-chạy-connectovercdp)

---

## 1. Khởi chạy trình duyệt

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
| `siteIsolation` | `false` | Bật site isolation (xem [Giới hạn](../README.vi.md#9-giới-hạn-hiện-tại)) |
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

## 2. Context và tuỳ chọn giả lập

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

## 3. Điều hướng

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

## 4. Tìm phần tử với Locator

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

## 5. Thao tác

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

## 6. Đọc dữ liệu và chờ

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

## 7. Chạy JavaScript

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

## 8. Bàn phím, chuột, cảm ứng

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

## 9. Iframe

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

## 10. Network: theo dõi và chặn request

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

## 11. Sự kiện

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

## 12. Dialog, popup, download, upload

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

## 13. Ảnh chụp màn hình và PDF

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

## 14. Cookie và storage state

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

## 15. Gọi PHP từ trang web

```php
$page->exposeFunction('sha256', fn(string $s) => hash('sha256', $s));
$page->evaluate('async () => await window.sha256("hello")');

$context->exposeBinding('whoAmI', fn(array $source) => $source['page']->url());
```

Hàm được đăng ký trước khi trang chạy, và vẫn còn sau mỗi lần điều hướng.

## 16. Timeout và xử lý lỗi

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

## 17. Gọi CDP trực tiếp

Dùng khi cần tính năng của Chrome mà API chưa bao phủ:

```php
$cdp = $page->newCDPSession();
$cdp->send('Performance.enable');
$metrics = $cdp->send('Performance.getMetrics');
$cdp->on('Network.webSocketFrameReceived', fn(array $p) => print($p['response']['payloadData']));

$browserCdp = $browser->newBrowserCDPSession();
```

## 18. Assertion với `expect()`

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

## 19. Test API (`APIRequestContext`)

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

## 20. Tracing (Trace Viewer của Playwright)

File trace mở được bằng chính Trace Viewer của Playwright: các thao tác, DOM snapshot trước và sau mỗi thao tác, ảnh chụp màn hình, network và console.

```php
$context->tracing()->start(['screenshots' => true, 'snapshots' => true]);
// ... các bước test ...
$context->tracing()->stop(['path' => 'trace.zip']);
```

Mở bằng `npx playwright show-trace trace.zip` hoặc kéo file vào [trace.playwright.dev](https://trace.playwright.dev). Dùng `startChunk()` / `stopChunk(['path' => ...])` để ghi mỗi test một file mà không phải khởi động lại, và `group('Login')` / `groupEnd()` để gom các bước. Ghi file zip cần `ext-zip`. Trace dài có thể ghi tạm ra đĩa bằng tuỳ chọn launch `tracesDir`.

## 21. Quay video

```php
$context = $browser->newContext(['recordVideo' => ['dir' => 'videos/', 'size' => ['width' => 800, 'height' => 450]]]);
$page = $context->newPage();
// ...
$page->close();                               // video hoàn chỉnh khi trang đã đóng
$page->video()->saveAs('videos/checkout.webm');
```

Video có định dạng WebM (VP8) giống Playwright. Cần **ffmpeg** để mã hoá (`apt-get install ffmpeg`, `brew install ffmpeg`), hoặc đặt `NATIVE_PLAYWRIGHT_FFMPEG=/đường/dẫn/ffmpeg`. Nếu không có ffmpeg dùng được, `newContext()` sẽ throw kèm hướng dẫn này.

## 22. HAR: ghi lại và phát lại

```php
// ghi mọi request của context vào file HAR (ghi khi đóng context)
$context = $browser->newContext(['recordHar' => ['path' => 'shop.har', 'urlFilter' => '**/api/**']]);
// ... sau đó phát lại khi không có mạng:
$context->routeFromHAR('shop.har', ['url' => '**/api/**', 'notFound' => 'fallback']);
// hoặc cập nhật HAR từ server thật:
$context->routeFromHAR('shop.har', ['update' => true]);
```

Đường dẫn `.zip` lưu body thành các file riêng, giống Playwright. `recordHar` còn nhận `content` (`embed`, `attach`, `omit`) và `mode` (`full`, `minimal`). `$page->routeFromHAR()` dùng cho từng trang.

## 23. Giả lập thời gian (`clock`)

```php
$page->clock()->install(['time' => '2025-01-01 09:00:00']);
$page->goto('/countdown');
$page->clock()->fastForward('05:00');           // 5 phút, mỗi timer đến hạn chạy một lần
$page->clock()->runFor(2000);                   // 2 giây, chạy mọi timer theo thứ tự
$page->clock()->pauseAt('2025-01-01 10:00:00');
$page->clock()->setFixedTime('2025-02-14');     // Date.now() đứng yên, timer vẫn chạy
```

Khoảng thời gian tính bằng mili giây hoặc dạng `"mm:ss"` / `"hh:mm:ss"`; mốc thời gian là `DateTimeInterface`, chuỗi ngày tháng hoặc epoch tính bằng mili giây.

## 24. WebSocket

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

## 25. Worker và service worker

```php
$worker = $page->expectEvent('worker', fn() => $page->click('#start'));
echo $worker->url(), ' ', $worker->evaluate('() => self.name');

$sw = $context->expectEvent('serviceworker', fn() => $page->goto('/pwa'));
$context->serviceWorkers();          // các service worker đang chạy
```

Request do service worker gửi xuất hiện trên context (`$context->on('request', …)`) với `$request->serviceWorker()` khác null. Đặt `'serviceWorkers' => 'block'` trong tuỳ chọn context để tắt chúng.

## 26. Lớp phủ: locator handler

Tự đóng banner cookie hay popup đăng ký mỗi khi chúng cản một thao tác:

```php
$page->addLocatorHandler($page->getByRole('dialog', ['name' => 'Cookies']), function () use ($page) {
    $page->getByRole('button', ['name' => 'Accept'])->click();
});
```

Tuỳ chọn: `times` (chạy tối đa N lần), `noWaitAfter` (không chờ lớp phủ biến mất). Gỡ bằng `removeLocatorHandler()`.

## 27. Coverage, accessibility, hiệu năng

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

## 28. Kết nối tới Chrome đang chạy (`connectOverCDP`)

```php
// chrome --remote-debugging-port=9222
$browser = Playwright::chromium()->connectOverCDP('http://127.0.0.1:9222');
$context = $browser->contexts()[0];        // profile có sẵn cùng các tab đang mở
$page = $context->pages()[0] ?? $context->newPage();
$browser->close();                         // chỉ ngắt kết nối; Chrome vẫn chạy
```

Cũng nhận endpoint `ws://…/devtools/browser/…` và `wss://` (dịch vụ trình duyệt từ xa), với `headers` để xác thực. `BrowserType::connect()` (giao thức server riêng của Playwright) không được hỗ trợ vì nó cần Node.

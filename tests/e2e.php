<?php
// End-to-end feature tests.
//   php -d extension=./native_playwright.so tests/e2e.php           (blocking)
//   php -d extension=./native_playwright.so tests/e2e.php swoole    (inside Swoole coroutines)
use NativePlaywright\Browser;
use NativePlaywright\Playwright;
use NativePlaywright\Route;
use NativePlaywright\Request;
use NativePlaywright\Dialog;
use NativePlaywright\ConsoleMessage;
use NativePlaywright\TimeoutError;
use NativePlaywright\Expect;
use NativePlaywright\ExpectError;
use function NativePlaywright\expect;

const BASE = 'http://127.0.0.1:8001';

$pass = 0;
$fail = 0;
$failures = [];
function check(string $name, Closure $fn): void
{
    global $pass, $fail, $failures;
    $t = microtime(true);
    try {
        $fn();
        $pass++;
        printf("  \033[32mPASS\033[0m %-45s %6.1f ms\n", $name, (microtime(true) - $t) * 1000);
    } catch (Throwable $e) {
        $fail++;
        $failures[] = $name;
        printf("  \033[31mFAIL\033[0m %-45s %s\n", $name, str_replace("\n", "\n         ", $e->getMessage()));
    }
}
function eq(mixed $a, mixed $b, string $msg = ''): void
{
    if ($a !== $b) {
        throw new RuntimeException(($msg ? "$msg: " : '') . 'expected ' . var_export($b, true) . ', got ' . var_export($a, true));
    }
}
function ok(mixed $v, string $msg = 'expected truthy'): void
{
    if (!$v) {
        throw new RuntimeException($msg);
    }
}

function suite(): void
{
    $browser = Playwright::chromium()->launch();
    echo 'Browser ', $browser->version(), "\n";

    $ctx = $browser->newContext(['baseURL' => BASE]);
    $page = $ctx->newPage();

    check('goto + response + title', function () use ($page) {
        $r = $page->goto('/index.html');
        eq($r?->status(), 200);
        ok($r->ok());
        eq($page->title(), 'Fixture');
        eq($page->url(), BASE . '/index.html');
    });

    check('getByRole / getByText / getByLabel', function () use ($page) {
        eq($page->getByRole('heading', ['name' => 'Welcome'])->textContent(), 'Welcome');
        eq($page->getByRole('link', ['name' => 'Second page'])->getAttribute('href'), '/second.html');
        eq($page->getByText('Banana')->innerText(), 'Banana split');
        eq($page->getByLabel('Full name')->getAttribute('id'), 'name');
        eq($page->getByLabel('Email')->getAttribute('name'), 'email');
        eq($page->getByPlaceholder('Your name')->count(), 1);
        eq($page->getByTestId('submit')->textContent(), 'Send');
        eq($page->getByRole('button', ['name' => 'Disabled'])->isDisabled(), true);
    });

    check('css / xpath / chaining / nth / filter', function () use ($page) {
        eq($page->locator('li')->count(), 3);
        eq($page->locator('li')->nth(1)->locator('b')->textContent(), 'split');
        eq($page->locator('li')->last()->textContent(), 'Cherry');
        eq($page->locator('xpath=//li[1]')->textContent(), 'Apple');
        eq($page->locator('li')->filter(['hasText' => 'cherry'])->count(), 1);
        eq($page->locator('li')->filter(['has' => $page->locator('b')])->count(), 1);
        eq($page->locator('li:has-text("Apple")')->count(), 1);
        eq($page->locator('li')->allTextContents(), ['Apple', 'Banana split', 'Cherry']);
        eq($page->locator('#hidden')->isVisible(), false);
        eq($page->locator('#hidden')->isHidden(), true);
    });

    check('strict mode violation', function () use ($page) {
        try {
            $page->locator('li')->textContent(['timeout' => 1000]);
            throw new RuntimeException('no error');
        } catch (NativePlaywright\Exception $e) {
            ok(str_contains($e->getMessage(), 'strict mode violation'), $e->getMessage());
        }
    });

    check('auto-wait for late element', function () use ($page) {
        eq($page->locator('.late')->textContent(), 'Loaded later');
    });

    check('fill / check / selectOption / submit', function () use ($page) {
        $page->getByLabel('Full name')->fill('Nguyen Van A');
        $page->locator('input[name=email]')->fill('a@example.com');
        $page->getByLabel('I agree')->check();
        eq($page->getByLabel('I agree')->isChecked(), true);
        eq($page->locator('select')->selectOption('Blue'), ['b']);
        $page->locator('textarea')->pressSequentially('hi there');
        $page->getByRole('button', ['name' => 'Send'])->click();
        $out = json_decode($page->locator('#out')->textContent(), true);
        eq($out['name'], 'Nguyen Van A');
        eq($out['email'], 'a@example.com');
        eq($out['agree'], 'on');
        eq($out['color'], 'b');
        eq($out['bio'], 'hi there');
        eq($page->getByLabel('Full name')->inputValue(), 'Nguyen Van A');
        $page->getByLabel('Full name')->clear();
        eq($page->getByLabel('Full name')->inputValue(), '');
    });

    check('keyboard shortcuts', function () use ($page) {
        $in = $page->getByLabel('Full name');
        $in->fill('hello world');
        $in->press('ControlOrMeta+A');
        $in->press('Backspace');
        eq($in->inputValue(), '');
        $in->pressSequentially('abc');
        $in->press('ArrowLeft');
        $in->press('Shift+ArrowLeft');
        $page->keyboard->type('X');
        eq($in->inputValue(), 'aXc');
    });

    check('click scrolls far element into view', function () use ($page) {
        $page->locator('#far')->click();
        eq($page->locator('#far')->textContent(), 'far-clicked');
    });

    check('click timeout on disabled', function () use ($page) {
        try {
            $page->getByRole('button', ['name' => 'Disabled'])->click(['timeout' => 300]);
            throw new RuntimeException('no timeout');
        } catch (TimeoutError $e) {
            ok(str_contains($e->getMessage(), 'not enabled'), $e->getMessage());
        }
    });

    check('evaluate (expr, fn+arg, locator, all)', function () use ($page) {
        eq($page->evaluate('1 + 2'), 3);
        eq($page->evaluate('(a) => a.x * 2', ['x' => 21]), 42);
        eq($page->evaluate('async () => { await new Promise(r => setTimeout(r, 10)); return "async"; }'), 'async');
        eq($page->locator('h1')->evaluate('el => el.tagName'), 'H1');
        eq($page->locator('li')->evaluateAll('(els, sep) => els.map(e => e.textContent).join(sep)', '|'), 'Apple|Banana split|Cherry');
        eq($page->evaluate('() => window.apiData'), ['items' => [1, 2, 3]]);
        eq($page->evaluate('Infinity'), INF);
    });

    check('waitForFunction / waitForSelector', function () use ($page) {
        $page->evaluate('() => setTimeout(() => window.flag = 7, 100)');
        eq($page->waitForFunction('() => window.flag'), 7);
        $page->evaluate('() => setTimeout(() => { const d = document.createElement("p"); d.id = "dyn"; d.textContent = "dyn"; document.body.prepend(d); }, 100)');
        ok($page->waitForSelector('#dyn') !== null);
        $page->locator('#dyn')->waitFor(['state' => 'attached']);
        $page->evaluate('() => document.getElementById("dyn").remove()');
        $page->locator('#dyn')->waitFor(['state' => 'detached']);
    });

    check('frames: same-origin + cross-origin', function () use ($page) {
        $fl = $page->frameLocator('iframe[name=inner]');
        $fl->getByRole('button')->click();
        eq($fl->getByRole('button')->textContent(), 'frame clicked');
        $x = $page->frameLocator('#xo');
        $x->getByPlaceholder('in frame')->fill('cross');
        eq($x->getByPlaceholder('in frame')->inputValue(), 'cross');
        $x->getByText('Frame button')->click();
        eq($x->getByRole('button')->textContent(), 'frame clicked');
        ok(count($page->frames()) >= 3, 'frames()');
        eq($page->frame('inner')?->title(), 'Frame');
    });

    check('dialogs: handler + auto-dismiss', function () use ($page) {
        $page->locator('#alert')->click();
        eq($page->evaluate('window.r'), false);
        $page->once('dialog', function (Dialog $d) {
            eq($d->message(), 'Sure?');
            $d->accept();
        });
        $page->locator('#alert')->click();
        eq($page->evaluate('window.r'), true);
    });

    check('console events', function () use ($page) {
        $msg = $page->expectConsoleMessage(fn() => $page->evaluate('() => console.warn("warned", 1, {a: 1})'));
        eq($msg->type(), 'warning');
        ok(str_starts_with($msg->text(), 'warned 1'), $msg->text());
    });

    check('pageerror event', function () use ($page) {
        $err = $page->expectEvent('pageerror', fn() => $page->evaluate('() => setTimeout(() => { throw new TypeError("boom") }, 0)'));
        eq($err->message(), 'boom');
        eq($err->name(), 'TypeError');
    });

    check('request/response events + body', function () use ($page) {
        $resp = $page->expectResponse('**/api/data.json?*', fn() => $page->evaluate('() => fetch("/api/data.json?x=1")'));
        eq($resp->status(), 200);
        eq($resp->json(), ['items' => [1, 2, 3]]);
        eq($resp->request()->method(), 'GET');
        ok(str_contains($resp->url(), 'x=1'));
    });

    check('route: fulfill / abort / continue+headers / fallback', function () use ($page, $ctx) {
        $page->route('**/api/mock', fn(Route $r) => $r->fulfill(['json' => ['mocked' => true]]));
        eq($page->evaluate('async () => (await fetch("/api/mock")).json()'), ['mocked' => true]);
        $page->route('**/blocked.png', fn(Route $r) => $r->abort());
        eq($page->evaluate('async () => { try { await fetch("/blocked.png"); return "ok"; } catch (e) { return "failed"; } }'), 'failed');
        $page->route('**/echo.php', fn(Route $r) => $r->fallback(['headers' => array_merge($r->request()->headers(), ['x-test' => 'from-fallback'])]));
        $page->route('**/echo.php', fn(Route $r) => $r->fallback());
        $j = $page->evaluate('async () => (await fetch("/echo.php")).json()');
        eq($j['x'], 'from-fallback');
        $ctx->route('/\/ctx-route$/', fn(Route $r) => $r->fulfill(['body' => 'ctx', 'contentType' => 'text/plain']));
        eq($page->evaluate('async () => (await fetch("/ctx-route")).text()'), 'ctx');
        $page->unrouteAll();
        $ctx->unrouteAll();
        eq($page->evaluate('async () => (await fetch("/echo.php")).json()')['x'], '');
    });

    check('exposeFunction / exposeBinding', function () use ($page) {
        $page->exposeFunction('phpSum', fn(int ...$n) => array_sum($n));
        eq($page->evaluate('() => phpSum(1, 2, 3)'), 6);
        $page->exposeBinding('whoami', fn(array $src) => $src['page']->title());
        eq($page->evaluate('() => whoami()'), 'Fixture');
    });

    check('navigation: link click, back, forward, reload', function () use ($page) {
        $page->expectNavigation(fn() => $page->getByRole('link', ['name' => 'Second page'])->click());
        eq($page->title(), 'Second');
        $page->goBack();
        eq($page->title(), 'Fixture');
        $page->goForward();
        eq($page->title(), 'Second');
        $r = $page->reload();
        eq($r?->status(), 200);
        $page->locator('#back')->click();
        $page->waitForURL('**/index.html#anchor');
        $page->waitForLoadState('domcontentloaded');
    });

    check('popup', function () use ($page) {
        $popup = $page->expectPopup(fn() => $page->locator('#pop')->click());
        $popup->waitForLoadState();
        eq($popup->title(), 'Second');
        ok($popup->opener() === $page);
        $popup->close();
        ok($popup->isClosed());
    });

    check('download', function () use ($page) {
        $d = $page->expectDownload(fn() => $page->locator('#dl')->click());
        eq($d->suggestedFilename(), 'report.txt');
        $path = sys_get_temp_dir() . '/pwlite-report.txt';
        $d->saveAs($path);
        eq(file_get_contents($path), 'report-body');
    });

    check('setInputFiles + filechooser', function () use ($page) {
        $page->goto('/index.html');
        $page->locator('#file')->setInputFiles(['name' => 'a.txt', 'mimeType' => 'text/plain', 'buffer' => 'abc']);
        eq($page->locator('#file')->evaluate('el => el.files[0].name + ":" + el.files[0].size'), 'a.txt:3');
        $fc = $page->expectFileChooser(fn() => $page->locator('#file')->click());
        $fc->setFiles(['name' => 'b.txt', 'buffer' => 'hello']);
        eq($page->locator('#file')->evaluate('el => el.files[0].name'), 'b.txt');
    });

    check('screenshot / element screenshot / pdf', function () use ($page) {
        $png = $page->screenshot();
        eq(substr($png, 1, 3), 'PNG');
        $full = $page->screenshot(['fullPage' => true, 'type' => 'jpeg', 'quality' => 50]);
        eq(substr($full, 0, 2), "\xFF\xD8");
        $el = $page->locator('h1')->screenshot();
        $info = getimagesizefromstring($el);
        ok($info !== false && $info[0] > 50 && $info[1] < 100, 'element size ' . json_encode($info));
        eq(substr($page->pdf(['format' => 'A4']), 0, 4), '%PDF');
    });

    check('setContent / content / addScriptTag / addInitScript', function () use ($page) {
        $page->addInitScript('window.__init = "yes"');
        $page->setContent('<div id=x>set</div>');
        eq($page->locator('#x')->textContent(), 'set');
        ok(str_contains($page->content(), '<div id="x">set</div>'));
        $page->addScriptTag(['content' => 'window.tag = 5']);
        eq($page->evaluate('window.tag'), 5);
        $page->goto('/second.html');
        eq($page->evaluate('window.__init'), 'yes');
    });

    check('mouse / hover / dblclick / drag', function () use ($page) {
        $page->setContent('<div id=a style="width:100px;height:100px;background:red" draggable=true></div>'
            . '<div id=b style="width:100px;height:100px;background:blue"></div>'
            . '<script>let log=[]; a.onmouseenter=()=>log.push("enter"); a.ondblclick=()=>log.push("dbl");'
            . 'b.addEventListener("dragover", e => e.preventDefault()); b.ondrop=()=>log.push("drop");</script>');
        $page->locator('#a')->hover();
        $page->locator('#a')->dblclick();
        $page->locator('#a')->dragTo($page->locator('#b'));
        $log = $page->evaluate('log');
        ok(in_array('enter', $log, true) && in_array('dbl', $log, true), json_encode($log));
        $page->mouse->wheel(0, 100);
    });

    check('cookies + storageState', function () use ($page, $ctx) {
        $page->goto('/cookie.php');
        $c = $ctx->cookies(BASE);
        eq($c[0]['name'] ?? null, 'session');
        $ctx->addCookies([['name' => 'k', 'value' => 'v', 'url' => BASE]]);
        eq(count($ctx->cookies()), 2);
        $page->evaluate('() => localStorage.setItem("ls", "1")');
        $state = $ctx->storageState();
        eq(count($state['cookies']), 2);
        eq($state['origins'][0]['localStorage'][0]['name'] ?? null, 'ls');
        $ctx->clearCookies(['name' => 'k']);
        eq(count($ctx->cookies()), 1);
        $ctx->clearCookies();
        eq($ctx->cookies(), []);
    });

    check('context options: UA, locale, headers, viewport, media, tz', function () use ($browser) {
        $c = $browser->newContext([
            'baseURL' => BASE, 'userAgent' => 'pwlite-test', 'locale' => 'vi-VN', 'timezoneId' => 'Asia/Ho_Chi_Minh',
            'extraHTTPHeaders' => ['X-Test' => 'hdr'], 'viewport' => ['width' => 800, 'height' => 600], 'colorScheme' => 'dark',
        ]);
        $p = $c->newPage();
        $p->goto('/echo.php');
        $j = json_decode($p->locator('body')->textContent(), true);
        eq($j['ua'], 'pwlite-test');
        eq($j['x'], 'hdr');
        ok(str_starts_with($j['lang'], 'vi-VN'), $j['lang']);
        eq($p->evaluate('innerWidth'), 800);
        eq($p->evaluate('matchMedia("(prefers-color-scheme: dark)").matches'), true);
        ok(in_array($p->evaluate('Intl.DateTimeFormat().resolvedOptions().timeZone'), ['Asia/Ho_Chi_Minh', 'Asia/Saigon'], true));
        eq($p->evaluate('navigator.language'), 'vi-VN');
        $p->setViewportSize(['width' => 500, 'height' => 400]);
        eq($p->evaluate('innerWidth'), 500);
        $p->emulateMedia(['media' => 'print']);
        eq($p->evaluate('matchMedia("print").matches'), true);
        $c->close();
    });

    check('device emulation + touch tap', function () use ($browser) {
        $p = $browser->newPage(Playwright::devices('iPhone 13') + ['baseURL' => BASE]);
        $p->setContent('<meta name="viewport" content="width=device-width"><button ontouchstart="this.textContent=\'touched\'">t</button>');
        $p->locator('button')->tap();
        eq($p->locator('button')->textContent(), 'touched');
        eq($p->evaluate('innerWidth'), 390);
        $p->close();
    });

    check('httpCredentials', function () use ($browser) {
        $c = $browser->newContext(['httpCredentials' => ['username' => 'u', 'password' => 'p']]);
        $p = $c->newPage();
        $p->goto(BASE . '/auth.php');
        eq($p->locator('body')->textContent(), 'authed');
        $c->close();
    });

    check('offline + geolocation + permissions', function () use ($browser) {
        $c = $browser->newContext(['baseURL' => BASE, 'geolocation' => ['latitude' => 10.8, 'longitude' => 106.6], 'permissions' => ['geolocation']]);
        $p = $c->newPage();
        $p->goto('/second.html');
        $pos = $p->evaluate('() => new Promise(r => navigator.geolocation.getCurrentPosition(p => r([p.coords.latitude, p.coords.longitude])))');
        eq($pos, [10.8, 106.6]);
        $c->setOffline(true);
        eq($p->evaluate('async () => { try { await fetch("/echo.php"); return "online"; } catch (e) { return "offline"; } }'), 'offline');
        $c->close();
    });

    check('context isolation + events', function () use ($browser) {
        $a = $browser->newContext(['baseURL' => BASE]);
        $b = $browser->newContext(['baseURL' => BASE]);
        $pa = $a->newPage();
        $pb = $b->newPage();
        $pa->goto('/cookie.php');
        $pb->goto('/second.html');
        eq(count($a->cookies()), 1);
        eq(count($b->cookies()), 0);
        $newPage = $a->expectPage(fn() => $pa->evaluate('() => window.open("/second.html")'));
        $newPage->waitForLoadState();
        eq($newPage->title(), 'Second');
        eq(count($a->pages()), 2);
        $a->close();
        $b->close();
        ok($pa->isClosed());
    });

    check('page.close + isClosed + errors after close', function () use ($ctx) {
        $p = $ctx->newPage();
        $p->close();
        ok($p->isClosed());
        try {
            $p->goto('/index.html');
            throw new RuntimeException('no error');
        } catch (NativePlaywright\Exception $e) {
            ok(true);
        }
    });

    check('goto error', function () use ($page) {
        try {
            $page->goto('http://127.0.0.1:65530/');
            throw new RuntimeException('no error');
        } catch (NativePlaywright\Exception $e) {
            ok(str_contains($e->getMessage(), 'ERR_CONNECTION_REFUSED'), $e->getMessage());
        }
    });


    check('expect: locator state matchers', function () use ($browser) {
        $p = $browser->newPage();
        $p->setContent('<button id=b>Go</button><button id=d disabled>No</button><div id=h hidden>x</div>'
            . '<input id=c type=checkbox checked><input id=i value="v1"><input id=e><input id=ro readonly value=r>'
            . '<div id=far style="margin-top:3000px">far</div>');
        expect($p->locator('#b'))->toBeVisible();
        expect($p->locator('#h'))->toBeHidden();
        expect($p->locator('#missing'))->toBeHidden();
        expect($p->locator('#b'))->toBeEnabled();
        expect($p->locator('#d'))->toBeDisabled();
        expect($p->locator('#c'))->toBeChecked();
        expect($p->locator('#c'))->not()->toBeChecked(['checked' => false]);
        expect($p->locator('#i'))->toBeEditable();
        expect($p->locator('#ro'))->not()->toBeEditable();
        expect($p->locator('#e'))->toBeEmpty();
        expect($p->locator('#b'))->toBeAttached();
        expect($p->locator('#nope'))->toBeAttached(['attached' => false]);
        expect($p->locator('#b'))->toBeInViewport();
        expect($p->locator('#far'))->not()->toBeInViewport();
        $p->locator('#e')->focus();
        expect($p->locator('#e'))->toBeFocused();
        $p->close();
    });

    check('expect: locator content matchers', function () use ($browser) {
        $p = $browser->newPage();
        $p->setContent('<h1 id=t class="big  title" style="color: rgb(255, 0, 0)" data-x="1">  Hello   World </h1>'
            . '<ul><li>One</li><li>Two</li><li>Three</li></ul>'
            . '<select id=s multiple><option value=a selected>A</option><option value=b selected>B</option><option value=c>C</option></select>'
            . '<input id=n aria-describedby=hint aria-invalid=true aria-errormessage=err><span id=hint>Your name</span><span id=err>Required</span>'
            . '<label for=n>Name</label>');
        $h = $p->locator('#t');
        expect($h)->toHaveText('Hello World');
        expect($h)->toHaveText('/hello/i');
        expect($h)->toHaveText('hello world', ['ignoreCase' => true]);
        expect($h)->toContainText('World');
        expect($h)->not()->toHaveText('Hello');
        expect($p->locator('li'))->toHaveText(['One', 'Two', 'Three']);
        expect($p->locator('li'))->toContainText(['On', 'Tw', 'Th']);
        expect($p->locator('li'))->toHaveCount(3);
        expect($h)->toHaveAttribute('data-x', '1');
        expect($h)->toHaveAttribute('data-x');
        expect($h)->not()->toHaveAttribute('data-y');
        expect($h)->toHaveClass('big title');
        expect($h)->toHaveClass('/title/');
        expect($h)->toContainClass('title');
        expect($h)->toHaveCSS('color', 'rgb(255, 0, 0)');
        expect($h)->toHaveId('t');
        expect($h)->toHaveRole('heading');
        expect($h)->toHaveJSProperty('tagName', 'H1');
        expect($p->locator('#s'))->toHaveValues(['a', 'b']);
        $p->locator('#n')->fill('x');
        expect($p->locator('#n'))->toHaveValue('x');
        expect($p->locator('#n'))->toHaveAccessibleName('Name');
        expect($p->locator('#n'))->toHaveAccessibleDescription('Your name');
        expect($p->locator('#n'))->toHaveAccessibleErrorMessage('Required');
        expect($p->locator('ul'))->toMatchAriaSnapshot("- list:\n  - listitem: One\n  - listitem: /Th.*/");
        expect($p->locator('body'))->toMatchAriaSnapshot('- heading "Hello World" [level=1]');
        $p->close();
    });

    check('expect: retries until the page catches up', function () use ($browser) {
        $p = $browser->newPage();
        $p->setContent('<div id=s>loading</div><script>setTimeout(() => { s.textContent = "ready"; document.title = "Done"; }, 400)</script>');
        expect($p->locator('#s'))->toHaveText('ready');
        expect($p)->toHaveTitle('Done');
        $p->close();
    });

    check('expect: failures, messages, soft, timeout', function () use ($browser) {
        $p = $browser->newPage();
        $p->setContent('<p>actual text</p>');
        $t0 = microtime(true);
        try {
            expect($p->locator('p'), 'custom message')->toHaveText('expected text', ['timeout' => 300]);
            throw new RuntimeException('no failure');
        } catch (ExpectError $e) {
            $m = $e->getMessage();
            ok(str_contains($m, 'custom message') && str_contains($m, 'toHaveText') && str_contains($m, '"expected text"')
                && str_contains($m, '"actual text"') && str_contains($m, 'Timeout: 300ms'), $m);
        }
        ok(microtime(true) - $t0 < 2, 'timeout honoured');
        try {
            expect($p->locator('p'))->not()->toBeVisible(['timeout' => 100]);
            throw new RuntimeException('no failure');
        } catch (ExpectError $e) {
            ok(str_contains($e->getMessage(), '.not.toBeVisible'), $e->getMessage());
        }
        Expect::clearSoftErrors();
        Expect::soft($p->locator('p'))->toHaveText('nope', ['timeout' => 100]);
        Expect::soft($p->locator('p'))->toHaveText('actual text');
        eq(count(Expect::softErrors()), 1);
        try {
            Expect::assertNoSoftErrors();
            throw new RuntimeException('no failure');
        } catch (ExpectError $e) {
            ok(str_contains($e->getMessage(), '1 soft assertion(s) failed'));
        }
        eq(Expect::softErrors(), []);
        $p->close();
    });

    check('expect: page, response, generic, poll', function () use ($page) {
        $r = $page->goto('/index.html');
        expect($r)->toBeOK();
        expect($page)->toHaveURL(BASE . '/index.html');
        expect($page)->toHaveURL('/index\.html$/');
        expect($page)->toHaveURL(fn(string $u) => str_ends_with($u, '/index.html'));
        expect($page)->toHaveTitle('/Fix/');
        expect(1 + 1)->toBe(2);
        expect(['a' => 1, 'b' => [1, 2]])->toEqual(['b' => [1, 2], 'a' => 1]);
        expect([1, 2, 3])->toContain(2);
        expect('hello world')->toContain('world');
        expect('hello')->toMatch('/^h.l+o$/');
        expect(['x' => ['y' => 5, 'z' => 1]])->toMatchObject(['x' => ['y' => 5]]);
        expect(['x' => ['y' => 5]])->toHaveProperty('x.y', 5);
        expect([1, 2])->toHaveLength(2);
        expect(0.1 + 0.2)->toBeCloseTo(0.3);
        expect(null)->toBeNull();
        expect(fn() => throw new LogicException('boom'))->toThrow('boom');
        expect(3)->not()->toBeGreaterThan(5);
        $n = 0;
        Expect::poll(function () use (&$n) { return ++$n; })->toBe(3);
        eq($n, 3);
    });

    check('expect: toHaveScreenshot baseline, match, mismatch', function () use ($browser) {
        $dir = sys_get_temp_dir() . '/np-shots-' . getmypid();
        @mkdir($dir);
        $path = "$dir/box.png";
        @unlink($path);
        $p = $browser->newPage(['viewport' => ['width' => 200, 'height' => 120]]);
        $p->setContent('<div style="width:80px;height:40px;background:#08f"></div>');
        try {
            expect($p)->toHaveScreenshot('', ['path' => $path]);
            throw new RuntimeException('first run should fail and write the baseline');
        } catch (ExpectError $e) {
            ok(str_contains($e->getMessage(), 'baseline did not exist') && is_file($path), $e->getMessage());
        }
        expect($p)->toHaveScreenshot('', ['path' => $path]);
        $p->setContent('<div style="width:80px;height:40px;background:#f80"></div>');
        try {
            expect($p)->toHaveScreenshot('', ['path' => $path, 'timeout' => 1000]);
            throw new RuntimeException('changed page should not match');
        } catch (ExpectError $e) {
            ok(str_contains($e->getMessage(), 'toHaveScreenshot') && is_file("$dir/box-actual.png"), $e->getMessage());
        }
        expect($p)->not()->toHaveScreenshot('', ['path' => $path, 'timeout' => 1000]);
        expect($p->locator('div'))->toHaveScreenshot('', ['path' => "$dir/div.png", 'update' => true]);
        expect($p->locator('div'))->toHaveScreenshot('', ['path' => "$dir/div.png"]);
        $p->close();
    });


    check('handles: JSHandle values and properties', function () use ($browser) {
        $p = $browser->newPage();
        $h = $p->evaluateHandle('() => ({ a: 1, b: [1, 2], s: "x" })');
        ok($h instanceof NativePlaywright\JSHandle && $h->asElement() === null);
        eq($h->getProperty('a')->jsonValue(), 1);
        eq(array_keys($h->getProperties()), ['a', 'b', 's']);
        eq($h->jsonValue(), ['a' => 1, 'b' => [1, 2], 's' => 'x']);
        eq($h->evaluate('(o, k) => o[k].length', 'b'), 2);
        eq($p->evaluateHandle('41 + 1')->jsonValue(), 42);
        $h->dispose();
        $p->close();
    });

    check('handles: ElementHandle queries, args and actions', function () use ($browser) {
        $p = $browser->newPage();
        $p->setContent('<ul><li>Apple</li><li>Banana</li></ul><input id=t><input id=c type=checkbox>'
            . '<button onclick="this.textContent=\'clicked\'">btn</button><iframe srcdoc="<p>in frame</p>"></iframe>');
        $li = $p->querySelector('li');
        ok($li instanceof NativePlaywright\ElementHandle);
        eq($li->textContent(), 'Apple');
        eq(count($p->querySelectorAll('li')), 2);
        eq($p->querySelector('#nope'), null);
        $ul = $p->querySelector('ul');
        eq($ul->querySelector('li:last-child')->innerText(), 'Banana');
        eq($ul->evalOnSelectorAll('li', 'els => els.length'), 2);
        eq($p->evaluate('(el) => el.tagName', $li), 'LI');
        $all = $p->querySelectorAll('li');
        eq($p->evaluate('([a, b]) => a.textContent + "+" + b.textContent', [$all[0], $all[1]]), 'Apple+Banana');
        eq($p->evaluate('(o) => o.el.textContent', ['el' => $all[1]]), 'Banana');
        $p->querySelector('#t')->fill('typed');
        eq($p->locator('#t')->inputValue(), 'typed');
        $c = $p->querySelector('#c');
        $c->check();
        ok($c->isChecked());
        $b = $p->querySelector('button');
        $b->click();
        eq($b->textContent(), 'clicked');
        ok($b->boundingBox() !== null);
        eq(substr($b->screenshot(), 1, 3), 'PNG');
        $frameEl = $p->querySelector('iframe');
        $p->waitForFunction('() => document.querySelector("iframe").contentDocument?.querySelector("p")');
        eq($frameEl->contentFrame()?->locator('p')->textContent(), 'in frame');
        ok($li->ownerFrame() === $p->mainFrame());
        $p->close();
    });

    check('handles: locator handles, waiting, stale handles', function () use ($browser) {
        $p = $browser->newPage();
        $p->setContent('<div id=a>A</div><div class=x>1</div><div class=x>2</div><div id=late hidden>late</div>'
            . '<script>setTimeout(() => late.hidden = false, 300)</script>');
        eq($p->locator('#a')->elementHandle()->textContent(), 'A');
        eq(count($p->locator('.x')->elementHandles()), 2);
        eq($p->locator('#a')->evaluateHandle('el => el.id')->jsonValue(), 'a');
        $late = $p->querySelector('#late');
        $late->waitForElementState('visible');
        ok($late->isVisible());
        $h = $p->waitForSelector('.x >> nth=1');
        eq($h?->textContent(), '2');
        $a = $p->querySelector('#a');
        $p->evaluate('() => document.getElementById("a").remove()');
        try {
            $a->click(['timeout' => 500]);
            throw new RuntimeException('stale handle should fail');
        } catch (NativePlaywright\Exception $e) {
            ok(str_contains($e->getMessage(), 'not attached'), $e->getMessage());
        }
        $p->close();
    });


    check('selectors.register custom engine', function () use ($browser) {
        static $registered = false;
        if (!$registered) {
            Playwright::selectors()->register('tagx', '({ query(root, s) { return root.querySelector(s); }, queryAll(root, s) { return Array.from(root.querySelectorAll(s)); } })');
            $registered = true;
        }
        $p = $browser->newPage();
        $p->setContent('<section><b>one</b><b>two</b></section>');
        eq($p->locator('tagx=b')->count(), 2);
        eq($p->locator('section >> tagx=b')->last()->textContent(), 'two');
        try {
            Playwright::selectors()->register('css', '({})');
            throw new RuntimeException('predefined name accepted');
        } catch (NativePlaywright\Exception $e) {
            ok(str_contains($e->getMessage(), 'predefined'));
        }
        $p->close();
    });

    check('launch: channel and env', function () {
        try {
            $exe = NativePlaywright\BrowserType::channelExecutable('chrome');
            $b = Playwright::chromium()->launch(['channel' => 'chrome']);
            ok($b->isConnected(), "launched $exe");
            $b->close();
        } catch (NativePlaywright\Exception $e) {
            ok(str_contains($e->getMessage(), "'chrome' is not found"), $e->getMessage());
        }
        $env = getenv();
        $env['TZ'] = 'Asia/Tokyo';
        $b = Playwright::chromium()->launch(['env' => $env]);
        try {
            $p = $b->newPage();
            eq($p->evaluate('new Date(2020, 0, 1).getTimezoneOffset()'), -540);
        } finally {
            $b->close();
        }
    });

    check('page: locator handlers, logs, headersArray, describe', function () use ($browser) {
        $p = $browser->newPage();
        $p->setContent('<div id=overlay style="position:fixed;inset:0;background:#0008"><button id=close onclick="overlay.remove()">Accept cookies</button></div>'
            . '<button id=go onclick="this.textContent=\'done\'">Go</button>'
            . '<script>console.log("hello log"); setTimeout(() => { throw new Error("late error"); }, 0)</script>');
        $p->addLocatorHandler($p->locator('#overlay'), fn($l) => $p->locator('#close')->click(), ['times' => 1]);
        $p->locator('#go')->click(['timeout' => 5000]);
        eq($p->locator('#go')->textContent(), 'done');
        $p->waitForFunction('() => true');
        ok(count(array_filter($p->consoleMessages(), fn($m) => $m->text() === 'hello log')) === 1, 'consoleMessages');
        $p->waitForTimeout(100);
        ok(count($p->pageErrors()) >= 1 && $p->pageErrors()[0]->message() === 'late error', 'pageErrors');
        $resp = $p->goto(BASE . '/index.html');
        $names = array_column($resp->headersArray(), 'name');
        ok(in_array('Content-Type', $names, true) || in_array('content-type', $names, true), json_encode($names));
        ok(count($p->requests()) >= 1);
        eq((string)$p->locator('h1')->describe('main heading'), 'main heading');
        $p->locator('h1')->highlight();
        eq($p->workers(), []);
        $p->close();
    });


    check('APIRequestContext: standalone client', function () {
        $api = Playwright::request()->newContext(['baseURL' => BASE, 'extraHTTPHeaders' => ['X-Extra' => 'e']]);
        $r = $api->get('/api/echo-request.php', ['params' => ['q' => 'x', 'flag' => true]]);
        expect($r)->toBeOK();
        $j = $r->json();
        eq($j['method'], 'GET');
        eq($j['query'], ['q' => 'x', 'flag' => 'true']);
        eq($j['headers']['x-extra'], 'e');
        eq($r->headers()['x-echo'], 'yes');
        eq($api->post('/api/echo-request.php', ['data' => ['a' => 1]])->json()['body'], '{"a":1}');
        eq($api->post('/api/echo-request.php', ['data' => ['a' => 1]])->json()['headers']['content-type'], 'application/json');
        eq($api->post('/api/echo-request.php', ['form' => ['f' => 'v']])->json()['post'], ['f' => 'v']);
        $m = $api->post('/api/echo-request.php', ['multipart' => ['field' => 'x', 'up' => ['name' => 'a.txt', 'mimeType' => 'text/plain', 'buffer' => 'hello']]])->json();
        eq($m['post'], ['field' => 'x']);
        eq($m['files']['up']['content'], 'hello');
        eq($api->put('/api/echo-request.php')->json()['method'], 'PUT');
        eq($api->delete('/api/echo-request.php')->json()['method'], 'DELETE');
        eq($api->head('/api/echo-request.php')->text(), '');
        eq($api->get('/api/redirect.php')->json()['query'], ['from' => 'redirect']);
        eq($api->get('/api/redirect.php', ['maxRedirects' => 0])->status(), 302);
        eq($api->post('/api/redirect.php?code=307', ['data' => 'keep'])->json()['body'], 'keep');
        $api->get('/api/set-cookie.php');
        eq($api->get('/api/echo-request.php')->json()['cookies'], ['api_cookie' => 'from-server']);
        eq($api->storageState()['cookies'][0]['name'], 'api_cookie');
        eq($api->get('/api/status.php?code=404')->ok(), false);
        try {
            $api->get('/api/status.php?code=500', ['failOnStatusCode' => true]);
            throw new RuntimeException('no failure');
        } catch (NativePlaywright\Exception $e) {
            ok(str_contains($e->getMessage(), '500'));
        }
        $auth = Playwright::request()->newContext(['httpCredentials' => ['username' => 'u', 'password' => 'p']]);
        eq($auth->get(BASE . '/auth.php')->text(), 'authed');
        $api->dispose();
        try {
            $api->get('/api/echo-request.php');
            throw new RuntimeException('disposed context still works');
        } catch (NativePlaywright\Exception $e) {
            ok(str_contains($e->getMessage(), 'disposed'));
        }
    });

    check('APIRequestContext: context.request shares cookies', function () use ($browser) {
        $c = $browser->newContext(['baseURL' => BASE]);
        $p = $c->newPage();
        $p->goto('/cookie.php');
        eq($c->request()->get('/api/echo-request.php')->json()['cookies']['session'] ?? null, 'abc123');
        $c->request()->get('/api/set-cookie.php');
        $names = array_column($c->cookies(), 'name');
        ok(in_array('api_cookie', $names, true), json_encode($names));
        $p->goto('/api/echo-request.php');
        eq(json_decode($p->locator('body')->textContent(), true)['cookies']['api_cookie'] ?? null, 'from-server');
        $c->close();
    });

    check('route.fetch modifies a real response', function () use ($browser) {
        $p = $browser->newPage(['baseURL' => BASE]);
        $p->route('**/api/data.json', function (Route $route) {
            $resp = $route->fetch();
            $j = $resp->json();
            $j['patched'] = true;
            $route->fulfill(['response' => $resp, 'json' => $j]);
        });
        $p->goto('/second.html');
        eq($p->evaluate('async () => (await fetch("/api/data.json")).json()'), ['items' => [1, 2, 3], 'patched' => true]);
        $p->route('**/api/set-cookie.php', fn(Route $r) => $r->fulfill(['response' => $r->fetch(), 'status' => 201]));
        eq($p->evaluate('async () => { const r = await fetch("/api/set-cookie.php"); return [r.status, await r.text()]; }'), [201, 'ok']);
        $p->close();
    });


    check('workers: dedicated worker evaluate and close', function () use ($browser) {
        $p = $browser->newPage();
        $p->setContent('<p>w</p>');
        $w = $p->expectEvent('worker', fn() => $p->evaluate('() => { window.w = new Worker(URL.createObjectURL(new Blob(["self.x = 7; onmessage = e => postMessage(e.data * 2)"], { type: "text/javascript" }))); }'));
        ok($w instanceof NativePlaywright\Worker);
        ok(str_starts_with($w->url(), 'blob:'), $w->url());
        eq($w->evaluate('self.x'), 7);
        eq($w->evaluate('(n) => n + self.x', 3), 10);
        eq($w->evaluateHandle('() => ({ k: 1 })')->jsonValue(), ['k' => 1]);
        eq(count($p->workers()), 1);
        $closed = $w->expectEvent('close', fn() => $p->evaluate('() => window.w.terminate()'));
        ok($closed === $w && $w->isClosed());
        eq($p->workers(), []);
        $p->close();
    });

    check('service workers: event, evaluate, block option', function () use ($browser) {
        $c = $browser->newContext(['baseURL' => BASE]);
        $p = $c->newPage();
        $sw = $c->expectEvent('serviceworker', fn() => $p->goto('/sw.html'));
        ok(str_ends_with($sw->url(), '/sw.js'), $sw->url());
        eq($p->evaluate('window.swResult'), 'registered');
        eq($sw->evaluate('self.swLoaded'), 'yes');
        eq(count($c->serviceWorkers()), 1);
        $c->close();
        $blocked = $browser->newContext(['baseURL' => BASE, 'serviceWorkers' => 'block']);
        $p = $blocked->newPage();
        $p->goto('/sw.html');
        eq($p->evaluate('window.swResult'), 'blocked: SecurityError');
        eq($blocked->serviceWorkers(), []);
        $blocked->close();
    });


    check('websockets: observe frames and close', function () use ($browser) {
        $p = $browser->newPage();
        $p->goto(BASE . '/second.html');
        $ws = $p->expectEvent('websocket', fn() => $p->evaluate('() => { window.s = new WebSocket("ws://127.0.0.1:8003/"); s.onopen = () => s.send("hi"); }'));
        eq($ws->url(), 'ws://127.0.0.1:8003/');
        $recv = $ws->waitForEvent('framereceived');
        eq($recv['payload'], 'echo:hi');
        $ws->expectEvent('close', fn() => $p->evaluate('() => s.close()'));
        ok($ws->isClosed());
        $p->close();
    });

    check('websockets: routeWebSocket mock, proxy, passthrough', function () use ($browser) {
        $p = $browser->newPage();
        $closed = [];
        $p->routeWebSocket('ws://127.0.0.1:9/mock', function (NativePlaywright\WebSocketRoute $ws) use (&$closed) {
            $ws->onMessage(fn(string $m) => $ws->send('mock:' . $m));
            $ws->onClose(function ($code, $reason) use (&$closed) { $closed[] = $code; });
        });
        $p->routeWebSocket('/:8003\/proxy$/', function (NativePlaywright\WebSocketRoute $ws) {
            $server = $ws->connectToServer();
            $ws->onMessage(fn(string $m) => $server->send(strtoupper($m)));
            $server->onMessage(fn(string $m) => $ws->send('[' . $m . ']'));
        });
        $p->goto(BASE . '/second.html');
        $talk = 'async (url) => { const s = new WebSocket(url); await new Promise((r, j) => { s.onopen = r; s.onerror = j; });'
            . ' const got = new Promise(r => s.onmessage = e => r(e.data)); s.send("abc"); const v = await got; s.close(4000, "bye"); return v; }';
        eq($p->evaluate($talk, 'ws://127.0.0.1:9/mock'), 'mock:abc');
        eq($p->evaluate($talk, 'ws://127.0.0.1:8003/proxy'), '[echo:ABC]');
        eq($p->evaluate($talk, 'ws://127.0.0.1:8003/plain'), 'echo:abc');
        $p->waitForTimeout(200);
        eq($closed, [4000]);
        $p->close();
    });


    check('site isolation: out-of-process iframes', function () {
        // a different site that always resolves to IPv4 127.0.0.1
        $b = Playwright::chromium()->launch(['siteIsolation' => true, 'args' => ['--host-resolver-rules=MAP oopif.test 127.0.0.1']]);
        try {
        $p = $b->newPage();
        $p->route('**/oopif-api.json', fn(Route $r) => $r->fulfill(['json' => ['mocked' => 'yes']]));
        $p->goto(BASE . '/second.html');
        $p->evaluate('() => new Promise(r => { const f = document.createElement("iframe"); f.id = "oop"; f.src = "http://oopif.test:8002/frame.html"; f.onload = r; document.body.prepend(f); })');
        $types = array_column($b->newBrowserCDPSession()->send('Target.getTargets')['targetInfos'], 'type');
        ok(in_array('iframe', $types, true), 'iframe should be out-of-process: ' . json_encode($types));
        $fl = $p->frameLocator('#oop');
        $fl->getByPlaceholder('in frame')->fill('oop text');
        eq($fl->getByPlaceholder('in frame')->inputValue(), 'oop text');
        $fl->getByRole('button')->click();
        expect($fl->getByRole('button'))->toHaveText('frame clicked');
        $frame = $p->frame(['url' => '/oopif\.test:8002/']);
        ok($frame !== null, 'frame() finds the OOPIF');
        eq($frame->evaluate('location.host'), 'oopif.test:8002');
        eq($frame->evaluate('async () => (await fetch("/oopif-api.json")).json()'), ['mocked' => 'yes']);
        ok($fl->getByRole('button')->boundingBox()['y'] > 0);
        } finally {
            $b->close();
        }
    });


    check('clock: install, pauseAt, runFor, fastForward, fixed/system time', function () use ($browser) {
        $c = $browser->newContext(['baseURL' => BASE]);
        $p = $c->newPage();
        $t0 = 1706860800000; // 2024-02-02T08:00:00Z
        $c->clock()->install(['time' => $t0]);
        $p->goto('/second.html');
        $now = $p->evaluate('Date.now()');
        ok($now >= $t0 && $now < $t0 + 10000, "installed time, got $now");
        $p->clock()->pauseAt($t0 + 3600000);
        eq($p->evaluate('Date.now()'), $t0 + 3600000);
        $p->waitForTimeout(100);
        eq($p->evaluate('Date.now()'), $t0 + 3600000, 'paused');
        $p->evaluate('() => { window.hits = []; setTimeout(() => hits.push("t5"), 5000); window.iv = setInterval(() => hits.push("i"), 1000); }');
        $p->clock()->runFor(3000);
        eq($p->evaluate('hits'), ['i', 'i', 'i']);
        $p->clock()->runFor('00:02');
        eq($p->evaluate('hits'), ['i', 'i', 'i', 'i', 't5', 'i']);
        $p->evaluate('() => { clearInterval(iv); hits = []; setTimeout(() => hits.push("late"), 60000); }');
        $p->clock()->fastForward('02:00');
        eq($p->evaluate('hits'), ['late']);
        eq($p->evaluate('Date.now()'), $t0 + 3600000 + 5000 + 120000);
        $p->clock()->setSystemTime($t0);
        eq($p->evaluate('new Date().getTime()'), $t0);
        $p->goto('/second.html');
        eq($p->evaluate('Date.now()'), $t0, 'state survives navigation');
        $p->clock()->resume();
        $p->waitForTimeout(300);
        ok($p->evaluate('Date.now()') > $t0, 'time flows after resume');
        $c->close();
        $c2 = $browser->newContext();
        $p2 = $c2->newPage();
        $c2->clock()->setFixedTime('2030-01-01T00:00:00Z');
        eq($p2->evaluate('new Date().toISOString()'), '2030-01-01T00:00:00.000Z');
        $p2->waitForTimeout(50);
        eq($p2->evaluate('Date.now()'), 1893456000000);
        $c2->close();
    });


    check('HAR: record, replay, update, zip', function () use ($browser) {
        $dir = sys_get_temp_dir() . '/np-har-' . getmypid();
        @mkdir($dir);
        $file = __DIR__ . '/www/har-fixture.txt';
        file_put_contents($file, 'version one');
        try {
            $c = $browser->newContext(['baseURL' => BASE, 'recordHar' => ['path' => "$dir/a.har"]]);
            $p = $c->newPage();
            $p->goto('/index.html');
            eq($p->evaluate('async () => (await fetch("/har-fixture.txt")).text()'), 'version one');
            $c->close();
            $har = json_decode(file_get_contents("$dir/a.har"), true);
            $urls = array_map(fn($e) => $e['request']['url'], $har['log']['entries']);
            ok(in_array(BASE . '/index.html', $urls, true), json_encode($urls));
            $idx = array_values(array_filter($har['log']['entries'], fn($e) => $e['request']['url'] === BASE . '/index.html'))[0];
            eq($idx['response']['status'], 200);
            ok(str_contains($idx['response']['content']['text'], '<title>Fixture</title>'));
            eq($har['log']['pages'][0]['id'], 'page@1');

            file_put_contents($file, 'version two');
            $c = $browser->newContext(['baseURL' => BASE]);
            $c->routeFromHAR("$dir/a.har");
            $p = $c->newPage();
            $p->goto('/index.html');
            eq($p->title(), 'Fixture');
            eq($p->evaluate('async () => (await fetch("/har-fixture.txt")).text()'), 'version one');
            eq($p->evaluate('async () => { try { await fetch("/not-in-har.txt"); return "loaded"; } catch (e) { return "aborted"; } }'), 'aborted');
            $c->close();

            $c = $browser->newContext(['baseURL' => BASE]);
            $p = $c->newPage();
            $p->routeFromHAR("$dir/a.har", ['notFound' => 'fallback']);
            $p->goto('/second.html');
            eq($p->evaluate('async () => (await fetch("/har-fixture.txt")).text()'), 'version one');
            eq($p->evaluate('async () => (await fetch("/api/status.php?code=201")).status'), 201);
            $c->close();

            $c = $browser->newContext(['baseURL' => BASE]);
            $c->routeFromHAR("$dir/u.har", ['update' => true, 'url' => '**/har-fixture.txt']);
            $p = $c->newPage();
            $p->goto('/second.html');
            $p->evaluate('async () => (await fetch("/har-fixture.txt")).text()');
            $c->close();
            $u = json_decode(file_get_contents("$dir/u.har"), true);
            eq(count($u['log']['entries']), 1);
            eq($u['log']['entries'][0]['response']['content']['text'], 'version two');

            if (class_exists('ZipArchive')) {
                $c = $browser->newContext(['baseURL' => BASE, 'recordHar' => ['path' => "$dir/z.zip", 'urlFilter' => '**/har-fixture.txt']]);
                $p = $c->newPage();
                $p->goto('/second.html');
                $p->evaluate('async () => (await fetch("/har-fixture.txt")).text()');
                $c->close();
                file_put_contents($file, 'version three');
                $c = $browser->newContext(['baseURL' => BASE]);
                $c->routeFromHAR("$dir/z.zip", ['url' => '**/har-fixture.txt']);
                $p = $c->newPage();
                $p->goto('/second.html');
                eq($p->evaluate('async () => (await fetch("/har-fixture.txt")).text()'), 'version two');
                $c->close();
            }
        } finally {
            @unlink($file);
        }
    });


    check('coverage, accessibility snapshot, browser tracing', function () use ($browser) {
        $p = $browser->newPage();
        $p->coverage()->startJSCoverage();
        $p->coverage()->startCSSCoverage();
        $p->goto(BASE . '/cov.html');
        $js = $p->coverage()->stopJSCoverage();
        $css = $p->coverage()->stopCSSCoverage();
        $cov = array_values(array_filter($js, fn($e) => str_ends_with($e['url'], '/cov.js')))[0] ?? null;
        ok($cov !== null && str_contains($cov['source'], 'function unused') && count($cov['functions']) >= 2, json_encode(array_column($js, 'url')));
        $sheet = array_values(array_filter($css, fn($e) => str_ends_with($e['url'], '/cov.css')))[0] ?? null;
        ok($sheet !== null, json_encode(array_column($css, 'url')));
        $usedText = implode('', array_map(fn($r) => substr($sheet['text'], $r['start'], $r['end'] - $r['start']), $sheet['ranges']));
        ok(str_contains($usedText, 'red') && !str_contains($usedText, 'blue'), $usedText);

        $p->setContent('<h1>Title</h1><button>Go</button><input type=checkbox checked aria-label=agree><div><span>plain</span></div>');
        $snap = $p->accessibility()->snapshot();
        eq($snap['role'], 'WebArea');
        $flat = [];
        $walk = function ($n) use (&$walk, &$flat) { $flat[] = $n; foreach ($n['children'] ?? [] as $c) $walk($c); };
        $walk($snap);
        $find = fn($role) => array_values(array_filter($flat, fn($n) => $n['role'] === $role))[0] ?? null;
        eq($find('button')['name'] ?? null, 'Go');
        eq($find('heading')['level'] ?? null, 1);
        eq($find('checkbox')['checked'] ?? null, true);
        $btn = $p->querySelector('button');
        eq($p->accessibility()->snapshot(['root' => $btn])['name'] ?? null, 'Go');

        $file = sys_get_temp_dir() . '/np-trace-' . getmypid() . '.json';
        $browser->startTracing($p, ['path' => $file, 'screenshots' => true]);
        $p->goto(BASE . '/second.html');
        $trace = $browser->stopTracing();
        ok(str_contains($trace, 'traceEvents') && filesize($file) === strlen($trace), 'trace size ' . strlen($trace));
        $p->close();
    });


    check('connectOverCDP to a running Chromium', function () {
        $exe = (new NativePlaywright\BrowserType())->executablePath();
        $dir = sys_get_temp_dir() . '/np-cdp-' . getmypid();
        @mkdir($dir);
        $proc = proc_open([$exe, '--headless', '--no-sandbox', '--remote-debugging-port=9333', "--user-data-dir=$dir", 'about:blank'],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        try {
            $deadline = microtime(true) + 10;
            while (microtime(true) < $deadline) {
                try {
                    NativePlaywright\BrowserType::cdpVersion('http://127.0.0.1:9333', [], 1);
                    break;
                } catch (NativePlaywright\Exception $e) {
                    usleep(100000);
                }
            }
            $b = Playwright::chromium()->connectOverCDP('http://127.0.0.1:9333');
            ok($b->isConnected());
            $default = $b->contexts()[0];
            ok(count($default->pages()) >= 1, 'existing page attached');
            $c = $b->newContext();
            $p = $c->newPage();
            $p->setContent('<h1>over cdp</h1>');
            eq($p->locator('h1')->textContent(), 'over cdp');
            eq($p->evaluate('1 + 1'), 2);
            $b->close();
            ok(!$b->isConnected());
            ok(proc_get_status($proc)['running'], 'close() only disconnects');
            $b2 = Playwright::chromium()->connectOverCDP(NativePlaywright\BrowserType::cdpVersion('http://127.0.0.1:9333')['webSocketDebuggerUrl']);
            eq($b2->contexts()[0]->pages()[0]->evaluate('2 * 21'), 42);
            $b2->close();
            try {
                Playwright::chromium()->connect('ws://127.0.0.1:1/');
                throw new RuntimeException('connect() should explain itself');
            } catch (NativePlaywright\Exception $e) {
                ok(str_contains($e->getMessage(), 'connectOverCDP'));
            }
        } finally {
            proc_terminate($proc, 9);
            proc_close($proc);
        }
    });


    check('tracing: trace.zip with actions, screenshots, snapshots, network, console', function () use ($browser) {
        if (!class_exists('ZipArchive')) {
            ok(true, 'zip extension missing: skipped');
            return;
        }
        $file = sys_get_temp_dir() . '/np-trace-' . getmypid() . '.zip';
        $c = $browser->newContext(['baseURL' => BASE]);
        $c->tracing()->start(['screenshots' => true, 'snapshots' => true, 'title' => 'e2e trace']);
        $p = $c->newPage();
        $p->goto('/index.html');
        $c->tracing()->group('form');
        $p->getByLabel('Full name')->fill('Traced');
        $p->getByRole('button', ['name' => 'Send'])->click();
        $c->tracing()->groupEnd();
        expect($p->getByLabel('Full name'))->toHaveValue('Traced');
        $p->evaluate('() => console.log("from trace")');
        try {
            $p->locator('#does-not-exist')->click(['timeout' => 200]);
        } catch (TimeoutError $e) {
        }
        $p->waitForTimeout(300);
        $c->tracing()->stop(['path' => $file]);
        $c->close();
        $zip = new ZipArchive();
        ok($zip->open($file) === true);
        $events = array_map(fn($l) => json_decode($l, true), array_filter(explode("\n", $zip->getFromName('trace.trace'))));
        eq($events[0]['type'], 'context-options');
        eq($events[0]['title'], 'e2e trace');
        $befores = array_values(array_filter($events, fn($e) => $e['type'] === 'before'));
        $titles = array_column($befores, 'title');
        foreach (['page.goto', 'form', 'locator.fill', 'locator.click', 'expect.toHaveValue', 'page.evaluate'] as $t) {
            ok(in_array($t, $titles, true), "$t missing in " . json_encode($titles));
        }
        $afters = array_column(array_values(array_filter($events, fn($e) => $e['type'] === 'after')), null, 'callId');
        foreach ($befores as $b) {
            ok(isset($afters[$b['callId']]), 'every action finished');
        }
        $failed = array_values(array_filter($befores, fn($b) => ($b['params']['selector'] ?? '') === '#does-not-exist'))[0];
        ok(str_contains($afters[$failed['callId']]['error']['message'] ?? '', 'Timeout'), 'failed action has an error');
        $fill = array_values(array_filter($befores, fn($b) => $b['title'] === 'locator.fill'))[0];
        $group = array_values(array_filter($befores, fn($b) => $b['title'] === 'form'))[0];
        eq($fill['parentId'] ?? null, $group['callId']);
        $frames = array_values(array_filter($events, fn($e) => $e['type'] === 'screencast-frame'));
        ok(count($frames) > 0 && $zip->locateName('resources/' . $frames[0]['sha1']) !== false, 'screencast frames stored');
        $snaps = array_values(array_filter($events, fn($e) => $e['type'] === 'frame-snapshot'));
        ok(count($snaps) >= 2 && $snaps[0]['snapshot']['html'][0] === 'HTML', 'DOM snapshots');
        ok(count(array_filter($events, fn($e) => $e['type'] === 'console' && $e['text'] === 'from trace')) === 1, 'console event');
        $net = array_map(fn($l) => json_decode($l, true), array_filter(explode("\n", (string)$zip->getFromName('trace.network'))));
        $idx = array_values(array_filter($net, fn($n) => $n['snapshot']['request']['url'] === BASE . '/index.html'))[0] ?? null;
        ok($idx !== null && $zip->locateName('resources/' . $idx['snapshot']['response']['content']['_sha1']) !== false, 'network body stored');
        $zip->close();
    });


    check('video recording (needs ffmpeg)', function () use ($browser) {
        try {
            NativePlaywright\Video::ffmpeg();
        } catch (NativePlaywright\Exception $e) {
            ok(true, 'no working ffmpeg: skipped');
            echo "         (skipped: no working ffmpeg)\n";
            return;
        }
        $dir = sys_get_temp_dir() . '/np-video-' . getmypid();
        $c = $browser->newContext(['recordVideo' => ['dir' => $dir, 'size' => ['width' => 320, 'height' => 240]]]);
        $p = $c->newPage();
        $p->setContent('<div id=b style="width:50px;height:50px;background:red;position:relative"></div>'
            . '<script>let x = 0; setInterval(() => { b.style.left = (x = (x + 5) % 250) + "px"; }, 30)</script>');
        $p->waitForTimeout(1000);
        $video = $p->video();
        ok($video !== null && str_starts_with($video->path(), $dir));
        try {
            $video->saveAs("$dir/copy.webm");
            throw new RuntimeException('saveAs before close should fail');
        } catch (NativePlaywright\Exception $e) {
            ok(str_contains($e->getMessage(), 'not yet closed'));
        }
        $p->close();
        $data = (string)file_get_contents($video->path());
        ok(strlen($data) > 1000 && str_starts_with($data, "\x1A\x45\xDF\xA3"), 'webm file, ' . strlen($data) . ' bytes');
        $video->saveAs("$dir/copy.webm");
        ok(filesize("$dir/copy.webm") === strlen($data));
        $video->delete();
        ok(!is_file($video->path()));
        $c->close();
    });

    check('signals close launched browsers; tracesDir', function () {
        if (!function_exists('pcntl_signal') || !getenv('EXT')) {
            ok(true, 'pcntl or EXT missing: skipped');
        } else {
            $code = '$b = NativePlaywright\Playwright::chromium()->launch(); $d = glob(sys_get_temp_dir() . "/native-playwright-*");'
                . ' echo $b->pid(), "\n"; fflush(STDOUT); sleep(30);';
            $proc = proc_open([PHP_BINARY, '-d', 'extension=' . getenv('EXT'), '-r', $code], [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
            $chrome = (int)trim((string)fgets($pipes[1]));
            ok($chrome > 0);
            $profiles = array_filter(glob(sys_get_temp_dir() . '/native-playwright-*'), fn($d) => is_dir($d));
            proc_terminate($proc, 15);
            $deadline = microtime(true) + 10;
            while (proc_get_status($proc)['running'] && microtime(true) < $deadline) {
                usleep(50000);
            }
            ok(!proc_get_status($proc)['running'], 'php exited on SIGTERM');
            proc_close($proc);
            usleep(300000);
            ok(!posix_kill($chrome, 0), 'chrome is gone');
            $left = array_filter(glob(sys_get_temp_dir() . '/native-playwright-*'), fn($d) => is_dir($d));
            ok(count($left) <= count($profiles) - 1, 'temporary profile removed');
        }
        if (!class_exists('ZipArchive')) {
            return;
        }
        $spool = sys_get_temp_dir() . '/np-traces-' . getmypid();
        $b = Playwright::chromium()->launch(['tracesDir' => $spool]);
        try {
            $c = $b->newContext();
            $c->tracing()->start(['screenshots' => true]);
            $p = $c->newPage();
            $p->setContent('<h1>spooled</h1>');
            $p->waitForTimeout(300);
            $c->tracing()->stop(['path' => "$spool/t.zip"]);
            $zip = new ZipArchive();
            $zip->open("$spool/t.zip");
            $names = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $names[] = $zip->getNameIndex($i);
            }
            ok(count(array_filter($names, fn($n) => str_starts_with($n, 'resources/'))) > 0, 'resources in zip');
            ok(glob("$spool/resources-*") === [], 'spool cleaned up');
        } finally {
            $b->close();
        }
    });

    check('CDP session', function () use ($page) {
        $s = $page->newCDPSession();
        $r = $s->send('Runtime.evaluate', ['expression' => '6*7', 'returnByValue' => true]);
        eq($r['result']['value'], 42);
    });

    if (extension_loaded('swoole') && Swoole\Coroutine::getCid() > 0) {
        check('swoole: HTTP client and expect.poll never block the worker', function () {
            $api = Playwright::request()->newContext(['baseURL' => BASE]);
            $wg = new Swoole\Coroutine\WaitGroup();
            $bodies = [];
            $starts = [];
            $ends = [];
            for ($i = 0; $i < 5; $i++) {
                $wg->add();
                go(function () use ($api, $wg, &$bodies, &$starts, &$ends) {
                    try {
                        $starts[] = microtime(true);
                        $bodies[] = $api->get('/api/slow.php')->text();
                        $ends[] = microtime(true);
                    } finally {
                        $wg->done();
                    }
                });
            }
            $wg->wait(10);
            eq($bodies, array_fill(0, 5, 'slow ok'));
            // a blocking client would start request N+1 only after request N finished
            ok(max($starts) < min($ends), sprintf('requests must overlap: last start %.3f, first end %.3f', max($starts), min($ends)));
            $flag = false;
            go(function () use (&$flag) { Swoole\Coroutine::sleep(0.2); $flag = true; });
            Expect::poll(function () use (&$flag) { return $flag; }, ['timeout' => 2000])->toBe(true);
        });

        check('swoole: 10 pages concurrently', function () use ($browser) {
            $wg = new Swoole\Coroutine\WaitGroup();
            $titles = [];
            $t0 = microtime(true);
            for ($i = 0; $i < 10; $i++) {
                $wg->add();
                go(function () use ($browser, $i, $wg, &$titles) {
                    try {
                        $p = $browser->newPage(['baseURL' => BASE]);
                        $p->setContent("<title>p$i</title><button onclick=\"setTimeout(()=>document.title='done$i',300)\">b</button>");
                        $p->locator('button')->click();
                        $p->waitForFunction("() => document.title === 'done$i'");
                        $titles[$i] = $p->title();
                        $p->close();
                    } finally {
                        $wg->done();
                    }
                });
            }
            $wg->wait(30);
            ksort($titles);
            eq(count($titles), 10);
            eq($titles[9], 'done9');
            $elapsed = microtime(true) - $t0;
            ok($elapsed < 3.0, "too slow for concurrent: {$elapsed}s");
        });
    }

    $browser->close();
    ok(!$browser->isConnected());
}

$swoole = ($argv[1] ?? '') === 'swoole';
echo $swoole ? "== Swoole coroutine mode ==\n" : "== Blocking mode ==\n";
$t0 = microtime(true);
if ($swoole) {
    Swoole\Coroutine\run(function () {
        suite();
    });
} else {
    suite();
}
printf("\n%d passed, %d failed in %.2fs\n", $pass, $fail, microtime(true) - $t0);
if ($failures) {
    echo 'Failed: ', implode(', ', $failures), "\n";
}
exit($fail ? 1 : 0);

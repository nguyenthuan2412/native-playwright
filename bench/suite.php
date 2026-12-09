<?php
// Feature-by-feature latency benchmark; bench/suite.mjs runs the same scenarios on Playwright (Node).
//   BASE=http://127.0.0.1:8011 php -d extension=native_playwright.so bench/suite.php > php.tsv
// Prints "<scenario>\t<ms per op>" (median of 3 rounds). Use bench/run-suite.sh to run both and compare.
use NativePlaywright\Playwright;
use NativePlaywright\Route;
use function NativePlaywright\expect;

const FORM = '<button id=b onclick="this.dataset.n=(+this.dataset.n||0)+1">Button</button>'
    . '<input id=i><input type=checkbox id=c><select id=s><option>a</option><option>b</option></select>'
    . '<input type=file id=f><div id=src draggable=true style="width:40px;height:40px">s</div><div id=dst style="width:40px;height:40px">d</div>'
    . '<ul>' . '<li class=x>item</li><li class=x>item</li><li class=x>item</li><li class=x>item</li><li class=x>item</li>' . '</ul>'
    . '<h1 title=t>Heading</h1><a href="#">Link</a><iframe srcdoc="<p>in frame</p>"></iframe>';

$base = getenv('BASE') ?: 'http://127.0.0.1:8011';
$results = [];
function bench(string $name, int $n, Closure $fn, ?Closure $setup = null): void
{
    global $results;
    $times = [];
    for ($round = 0; $round < 3; $round++) {
        $setup && $setup();
        $fn(0); // warm-up
        $t = hrtime(true);
        for ($i = 1; $i <= $n; $i++) {
            $fn($i);
        }
        $times[] = (hrtime(true) - $t) / 1e6 / $n;
    }
    sort($times);
    $results[$name] = $times[1];
    fprintf(STDERR, "%-34s %9.3f ms\n", $name, $times[1]);
    printf("%s\t%.4f\n", $name, $times[1]);
}

// ------------------------------------------------------------ lifecycle
bench('launch + close', 3, function () { Playwright::chromium()->launch()->close(); });
$browser = Playwright::chromium()->launch();
bench('newContext + close', 20, function () use ($browser) { $browser->newContext()->close(); });
$ctx = $browser->newContext(['baseURL' => $base]);
bench('newPage + close', 20, function () use ($ctx) { $ctx->newPage()->close(); });
$page = $ctx->newPage();

// ------------------------------------------------------------ navigation
bench('goto (local http)', 30, function () use ($page) { $page->goto('/second.html'); });
bench('reload', 30, function () use ($page) { $page->reload(); });
bench('setContent', 100, function () use ($page) { $page->setContent(FORM); });
$page->setContent(FORM);

// ------------------------------------------------------------ JavaScript
bench('evaluate 1+1', 1000, function () use ($page) { $page->evaluate('1+1'); });
bench('evaluate with object arg', 500, function () use ($page) { $page->evaluate('a => a.x.length', ['x' => range(1, 50)]); });
bench('evaluateHandle + dispose', 200, function () use ($page) { $page->evaluateHandle('() => document.body')->dispose(); });
$page->exposeFunction('phpAdd', fn($a, $b) => $a + $b);
bench('exposeFunction call from page', 200, function () use ($page) { $page->evaluate('() => window.phpAdd(1, 2)'); });
bench('waitForFunction (already true)', 200, function () use ($page) { $page->waitForFunction('() => true'); });

// ------------------------------------------------------------ locators / reading
bench('locator.count', 300, function () use ($page) { $page->locator('li')->count(); });
bench('locator.textContent', 300, function () use ($page) { $page->locator('h1')->textContent(); });
bench('locator.getAttribute', 300, function () use ($page) { $page->locator('h1')->getAttribute('title'); });
bench('locator.innerText', 300, function () use ($page) { $page->locator('h1')->innerText(); });
bench('locator.isVisible', 300, function () use ($page) { $page->locator('h1')->isVisible(); });
bench('getByRole(name).textContent', 300, function () use ($page) { $page->getByRole('heading', ['name' => 'Heading'])->textContent(); });
bench('filter(hasText).nth.textContent', 300, function () use ($page) { $page->locator('li')->filter(['hasText' => 'item'])->nth(2)->textContent(); });
bench('allTextContents (5)', 300, function () use ($page) { $page->locator('li')->allTextContents(); });
bench('evalOnSelectorAll', 300, function () use ($page) { $page->evalOnSelectorAll('li', 'els => els.length'); });
bench('frameLocator.textContent', 200, function () use ($page) { $page->frameLocator('iframe')->locator('p')->textContent(); });
bench('ariaSnapshot', 100, function () use ($page) { $page->locator('body')->ariaSnapshot(); });

// ------------------------------------------------------------ actions
bench('click', 200, function () use ($page) { $page->locator('#b')->click(); });
bench('dblclick', 100, function () use ($page) { $page->locator('#b')->dblclick(); });
bench('hover', 200, function () use ($page) { $page->locator('#b')->hover(); });
bench('fill', 200, function ($i) use ($page) { $page->locator('#i')->fill("value $i"); });
bench('pressSequentially (10 chars)', 50, function () use ($page) { $page->locator('#i')->pressSequentially('abcdefghij'); });
bench('press Enter', 200, function () use ($page) { $page->locator('#i')->press('Enter'); });
bench('check / uncheck', 200, function ($i) use ($page) { $i % 2 ? $page->locator('#c')->check() : $page->locator('#c')->uncheck(); });
bench('selectOption', 200, function ($i) use ($page) { $page->locator('#s')->selectOption($i % 2 ? 'a' : 'b'); });
bench('setInputFiles (buffer)', 100, function () use ($page) { $page->locator('#f')->setInputFiles(['name' => 'a.txt', 'mimeType' => 'text/plain', 'buffer' => 'hello']); });
bench('focus', 200, function () use ($page) { $page->locator('#i')->focus(); });
bench('dragTo', 50, function () use ($page) { $page->locator('#src')->dragTo($page->locator('#dst')); });
bench('keyboard.type (10 chars)', 50, function () use ($page) { $page->keyboard->type('abcdefghij'); });
bench('mouse.click (x, y)', 200, function () use ($page) { $page->mouse->click(5, 5); });

// ------------------------------------------------------------ assertions
bench('expect toHaveText', 200, function () use ($page) { expect($page->locator('h1'))->toHaveText('Heading'); });
bench('expect toBeVisible', 200, function () use ($page) { expect($page->locator('h1'))->toBeVisible(); });
bench('expect toHaveCount', 200, function () use ($page) { expect($page->locator('li'))->toHaveCount(5); });
bench('expect page toHaveTitle', 200, function () use ($page) { expect($page)->toHaveTitle(''); });

// ------------------------------------------------------------ network
$page->goto('/index.html');
$page->route('**/bench-fulfill', fn(Route $r) => $r->fulfill(['body' => 'ok']));
bench('route.fulfill (fetch from page)', 100, function () use ($page) { $page->evaluate('() => fetch("/bench-fulfill").then(r => r.text())'); });
$page->route('**/api/data.json', fn(Route $r) => $r->continue());
bench('route.continue (fetch from page)', 100, function () use ($page) { $page->evaluate('() => fetch("/api/data.json").then(r => r.text())'); });
$page->unrouteAll();
bench('fetch without routes (baseline)', 100, function () use ($page) { $page->evaluate('() => fetch("/api/data.json").then(r => r.text())'); });
bench('expectResponse around fetch', 100, function () use ($page) {
    $page->expectResponse('**/api/data.json', fn() => $page->evaluate('() => { fetch("/api/data.json"); }'));
});
$api = Playwright::request()->newContext(['baseURL' => $base]);
bench('APIRequestContext.get', 200, function () use ($api) { $api->get('/api/data.json')->body(); });
bench('addCookies + cookies', 200, function ($i) use ($ctx, $base) { $ctx->addCookies([['name' => 'k', 'value' => "v$i", 'url' => $base]]); $ctx->cookies(); });
bench('storageState', 100, function () use ($ctx) { $ctx->storageState(); });

// ------------------------------------------------------------ capture
$page->setContent(FORM);
bench('screenshot png (viewport)', 30, function () use ($page) { $page->screenshot(); });
bench('screenshot jpeg (viewport)', 30, function () use ($page) { $page->screenshot(['type' => 'jpeg', 'quality' => 80]); });
bench('screenshot fullPage', 20, function () use ($page) { $page->screenshot(['fullPage' => true]); });
bench('element screenshot', 30, function () use ($page) { $page->locator('h1')->screenshot(); });
bench('pdf', 10, function () use ($page) { $page->pdf(); });

// ------------------------------------------------------------ events
bench('console event', 200, function () use ($page) { $page->expectConsoleMessage(fn() => $page->evaluate('() => console.log("x")')); });
bench('dialog accept', 100, function () use ($page) {
    $page->once('dialog', fn($d) => $d->accept());
    $page->evaluate('() => alert("x")');
});
$page->setContent('<a target=_blank href="' . $base . '/second.html">pop</a><a id=dl href="' . $base . '/download.php">dl</a>');
bench('popup (open + close)', 20, function () use ($page) { $page->expectPopup(fn() => $page->locator('a')->first()->click())->close(); });
bench('download', 20, function () use ($page) { $page->expectDownload(fn() => $page->locator('#dl')->click())->path(); });

// ------------------------------------------------------------ tools
bench('clock install + runFor', 50, function () use ($ctx) {
    $p = $ctx->newPage();
    $p->clock()->install();
    $p->clock()->runFor(1000);
    $p->close();
});
$tmp = sys_get_temp_dir() . '/np-bench-trace-' . getmypid() . '.zip';
if (class_exists(ZipArchive::class)) {
    bench('tracing: 10 actions -> trace.zip', 5, function () use ($browser, $tmp) {
        $c = $browser->newContext();
        $c->tracing()->start(['screenshots' => true, 'snapshots' => true]);
        $p = $c->newPage();
        $p->setContent(FORM);
        for ($k = 0; $k < 10; $k++) {
            $p->locator('#b')->click();
        }
        $c->tracing()->stop(['path' => $tmp]);
        $c->close();
    });
    @unlink($tmp);
}
$har = sys_get_temp_dir() . '/np-bench-' . getmypid() . '.har';
bench('recordHar: 5 requests', 10, function () use ($browser, $base, $har) {
    $c = $browser->newContext(['recordHar' => ['path' => $har]]);
    $p = $c->newPage();
    $p->goto("$base/second.html");
    $p->evaluate('() => Promise.all([1,2,3,4].map(i => fetch("/api/data.json?" + i)))');
    $c->close();
});
bench('routeFromHAR: replay 5 requests', 20, function () use ($browser, $base, $har) {
    $c = $browser->newContext();
    $c->routeFromHAR($har);
    $p = $c->newPage();
    $p->goto("$base/second.html");
    $p->evaluate('() => Promise.all([1,2,3,4].map(i => fetch("/api/data.json?" + i)))');
    $c->close();
});
@unlink($har);
bench('coverage: JS start/goto/stop', 20, function () use ($page) {
    $page->coverage()->startJSCoverage();
    $page->goto('/index.html');
    $page->coverage()->stopJSCoverage();
});
bench('CDPSession send', 500, function () use ($page) {
    static $s = null;
    $s ??= $page->newCDPSession();
    $s->send('Runtime.evaluate', ['expression' => '1']);
});

$api->dispose();
$browser->close();

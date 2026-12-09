<?php
// Records a trace, opens it in Playwright's real Trace Viewer and checks what the viewer shows.
//   php -d extension=... tests/trace-viewer.php <viewer-port> <trace.zip>
use NativePlaywright\Playwright;
use function NativePlaywright\expect;

[$_, $port, $file] = $argv + [null, '9500', sys_get_temp_dir() . '/np-viewer.zip'];
$mode = $argv[3] ?? 'record';
$b = Playwright::chromium()->launch();
try {
    if ($mode === 'record') {
        $c = $b->newContext(['baseURL' => 'http://127.0.0.1:8001']);
        $c->tracing()->start(['screenshots' => true, 'snapshots' => true, 'title' => 'viewer check']);
        $p = $c->newPage();
        $p->goto('/index.html');
        $p->getByLabel('Full name')->fill('Traced name');
        $p->getByRole('button', ['name' => 'Send'])->click();
        expect($p->locator('#out'))->toContainText('Traced name');
        $c->tracing()->stop(['path' => $file]);
        echo "recorded $file\n";
        exit(0);
    }
    $p = $b->newPage(['viewport' => ['width' => 1400, 'height' => 900]]);
    $p->goto("http://127.0.0.1:$port/");
    foreach (['page.goto', 'locator.fill', 'locator.click', 'expect.toContainText'] as $action) {
        expect($p->getByText($action, ['exact' => true])->first())->toBeVisible(['timeout' => 15000]);
    }
    expect($p->getByText('mouse.click', ['exact' => true]))->toHaveCount(0);
    $p->getByText('locator.fill', ['exact' => true])->first()->click();
    $p->getByText('After', ['exact' => true])->click();
    $ok = false;
    for ($i = 0; $i < 50 && !$ok; $i++) {
        foreach ($p->frames() as $f) {
            if (str_contains($f->url(), '/snapshot/')) {
                try {
                    $ok = $ok || $f->evaluate('() => document.querySelector("#name")?.value') === 'Traced name';
                } catch (Throwable $e) {
                }
            }
        }
        $p->waitForTimeout(200);
    }
    if (!$ok) {
        $p->screenshot(['path' => sys_get_temp_dir() . '/np-viewer-fail.png']);
        throw new RuntimeException('the "after" snapshot of locator.fill does not show the filled value');
    }
    echo "Trace Viewer OK: actions listed, DOM snapshot rendered\n";
} finally {
    $b->close();
}

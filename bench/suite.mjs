// Same scenarios as bench/suite.php, on Playwright for Node (needs @playwright/test in bench/node_modules).
//   BASE=http://127.0.0.1:8011 node bench/suite.mjs > node.tsv
import { chromium, request, expect } from '@playwright/test';
import { tmpdir } from 'node:os';
import { unlinkSync } from 'node:fs';

const FORM = '<button id=b onclick="this.dataset.n=(+this.dataset.n||0)+1">Button</button>'
  + '<input id=i><input type=checkbox id=c><select id=s><option>a</option><option>b</option></select>'
  + '<input type=file id=f><div id=src draggable=true style="width:40px;height:40px">s</div><div id=dst style="width:40px;height:40px">d</div>'
  + '<ul>' + '<li class=x>item</li>'.repeat(5) + '</ul>'
  + '<h1 title=t>Heading</h1><a href="#">Link</a><iframe srcdoc="<p>in frame</p>"></iframe>';
const base = process.env.BASE ?? 'http://127.0.0.1:8011';
const exe = process.env.NATIVE_PLAYWRIGHT_CHROME;

async function bench(name, n, fn) {
  const times = [];
  for (let round = 0; round < 3; round++) {
    await fn(0);
    const t = performance.now();
    for (let i = 1; i <= n; i++) await fn(i);
    times.push((performance.now() - t) / n);
  }
  times.sort((a, b) => a - b);
  process.stderr.write(`${name.padEnd(34)} ${times[1].toFixed(3).padStart(9)} ms\n`);
  process.stdout.write(`${name}\t${times[1].toFixed(4)}\n`);
}

// ------------------------------------------------------------ lifecycle
await bench('launch + close', 3, async () => (await chromium.launch({ executablePath: exe })).close());
const browser = await chromium.launch({ executablePath: exe });
await bench('newContext + close', 20, async () => (await browser.newContext()).close());
const ctx = await browser.newContext({ baseURL: base });
await bench('newPage + close', 20, async () => (await ctx.newPage()).close());
const page = await ctx.newPage();

// ------------------------------------------------------------ navigation
await bench('goto (local http)', 30, () => page.goto('/second.html'));
await bench('reload', 30, () => page.reload());
await bench('setContent', 100, () => page.setContent(FORM));
await page.setContent(FORM);

// ------------------------------------------------------------ JavaScript
await bench('evaluate 1+1', 1000, () => page.evaluate('1+1'));
const arr = Array.from({ length: 50 }, (_, i) => i + 1);
await bench('evaluate with object arg', 500, () => page.evaluate(a => a.x.length, { x: arr }));
await bench('evaluateHandle + dispose', 200, async () => (await page.evaluateHandle(() => document.body)).dispose());
await page.exposeFunction('phpAdd', (a, b) => a + b);
await bench('exposeFunction call from page', 200, () => page.evaluate(() => window.phpAdd(1, 2)));
await bench('waitForFunction (already true)', 200, () => page.waitForFunction(() => true));

// ------------------------------------------------------------ locators / reading
await bench('locator.count', 300, () => page.locator('li').count());
await bench('locator.textContent', 300, () => page.locator('h1').textContent());
await bench('locator.getAttribute', 300, () => page.locator('h1').getAttribute('title'));
await bench('locator.innerText', 300, () => page.locator('h1').innerText());
await bench('locator.isVisible', 300, () => page.locator('h1').isVisible());
await bench('getByRole(name).textContent', 300, () => page.getByRole('heading', { name: 'Heading' }).textContent());
await bench('filter(hasText).nth.textContent', 300, () => page.locator('li').filter({ hasText: 'item' }).nth(2).textContent());
await bench('allTextContents (5)', 300, () => page.locator('li').allTextContents());
await bench('evalOnSelectorAll', 300, () => page.$$eval('li', els => els.length));
await bench('frameLocator.textContent', 200, () => page.frameLocator('iframe').locator('p').textContent());
await bench('ariaSnapshot', 100, () => page.locator('body').ariaSnapshot());

// ------------------------------------------------------------ actions
await bench('click', 200, () => page.locator('#b').click());
await bench('dblclick', 100, () => page.locator('#b').dblclick());
await bench('hover', 200, () => page.locator('#b').hover());
await bench('fill', 200, i => page.locator('#i').fill(`value ${i}`));
await bench('pressSequentially (10 chars)', 50, () => page.locator('#i').pressSequentially('abcdefghij'));
await bench('press Enter', 200, () => page.locator('#i').press('Enter'));
await bench('check / uncheck', 200, i => i % 2 ? page.locator('#c').check() : page.locator('#c').uncheck());
await bench('selectOption', 200, i => page.locator('#s').selectOption(i % 2 ? 'a' : 'b'));
await bench('setInputFiles (buffer)', 100, () => page.locator('#f').setInputFiles({ name: 'a.txt', mimeType: 'text/plain', buffer: Buffer.from('hello') }));
await bench('focus', 200, () => page.locator('#i').focus());
await bench('dragTo', 50, () => page.locator('#src').dragTo(page.locator('#dst')));
await bench('keyboard.type (10 chars)', 50, () => page.keyboard.type('abcdefghij'));
await bench('mouse.click (x, y)', 200, () => page.mouse.click(5, 5));

// ------------------------------------------------------------ assertions
await bench('expect toHaveText', 200, () => expect(page.locator('h1')).toHaveText('Heading'));
await bench('expect toBeVisible', 200, () => expect(page.locator('h1')).toBeVisible());
await bench('expect toHaveCount', 200, () => expect(page.locator('li')).toHaveCount(5));
await bench('expect page toHaveTitle', 200, () => expect(page).toHaveTitle(''));

// ------------------------------------------------------------ network
await page.goto('/index.html');
await page.route('**/bench-fulfill', r => r.fulfill({ body: 'ok' }));
await bench('route.fulfill (fetch from page)', 100, () => page.evaluate(() => fetch('/bench-fulfill').then(r => r.text())));
await page.route('**/api/data.json', r => r.continue());
await bench('route.continue (fetch from page)', 100, () => page.evaluate(() => fetch('/api/data.json').then(r => r.text())));
await page.unrouteAll();
await bench('fetch without routes (baseline)', 100, () => page.evaluate(() => fetch('/api/data.json').then(r => r.text())));
await bench('expectResponse around fetch', 100, () => Promise.all([page.waitForResponse('**/api/data.json'), page.evaluate(() => { fetch('/api/data.json'); })]));
const api = await request.newContext({ baseURL: base });
await bench('APIRequestContext.get', 200, async () => (await api.get('/api/data.json')).body());
await bench('addCookies + cookies', 200, async i => { await ctx.addCookies([{ name: 'k', value: `v${i}`, url: base }]); await ctx.cookies(); });
await bench('storageState', 100, () => ctx.storageState());

// ------------------------------------------------------------ capture
await page.setContent(FORM);
await bench('screenshot png (viewport)', 30, () => page.screenshot());
await bench('screenshot jpeg (viewport)', 30, () => page.screenshot({ type: 'jpeg', quality: 80 }));
await bench('screenshot fullPage', 20, () => page.screenshot({ fullPage: true }));
await bench('element screenshot', 30, () => page.locator('h1').screenshot());
await bench('pdf', 10, () => page.pdf());

// ------------------------------------------------------------ events
await bench('console event', 200, () => Promise.all([page.waitForEvent('console'), page.evaluate(() => console.log('x'))]));
await bench('dialog accept', 100, async () => {
  page.once('dialog', d => d.accept());
  await page.evaluate(() => alert('x'));
});
await page.setContent(`<a target=_blank href="${base}/second.html">pop</a><a id=dl href="${base}/download.php">dl</a>`);
await bench('popup (open + close)', 20, async () => {
  const [p] = await Promise.all([page.waitForEvent('popup'), page.locator('a').first().click()]);
  await p.close();
});
await bench('download', 20, async () => {
  const [d] = await Promise.all([page.waitForEvent('download'), page.locator('#dl').click()]);
  await d.path();
});

// ------------------------------------------------------------ tools
await bench('clock install + runFor', 50, async () => {
  const p = await ctx.newPage();
  await p.clock.install();
  await p.clock.runFor(1000);
  await p.close();
});
const tmp = `${tmpdir()}/np-bench-trace-${process.pid}.zip`;
await bench('tracing: 10 actions -> trace.zip', 5, async () => {
  const c = await browser.newContext();
  await c.tracing.start({ screenshots: true, snapshots: true });
  const p = await c.newPage();
  await p.setContent(FORM);
  for (let k = 0; k < 10; k++) await p.locator('#b').click();
  await c.tracing.stop({ path: tmp });
  await c.close();
});
try { unlinkSync(tmp); } catch {}
const har = `${tmpdir()}/np-bench-${process.pid}.har`;
await bench('recordHar: 5 requests', 10, async () => {
  const c = await browser.newContext({ recordHar: { path: har } });
  const p = await c.newPage();
  await p.goto(`${base}/second.html`);
  await p.evaluate(() => Promise.all([1, 2, 3, 4].map(i => fetch('/api/data.json?' + i))));
  await c.close();
});
await bench('routeFromHAR: replay 5 requests', 20, async () => {
  const c = await browser.newContext();
  await c.routeFromHAR(har);
  const p = await c.newPage();
  await p.goto(`${base}/second.html`);
  await p.evaluate(() => Promise.all([1, 2, 3, 4].map(i => fetch('/api/data.json?' + i))));
  await c.close();
});
try { unlinkSync(har); } catch {}
await bench('coverage: JS start/goto/stop', 20, async () => {
  await page.coverage.startJSCoverage();
  await page.goto('/index.html');
  await page.coverage.stopJSCoverage();
});
const s = await page.context().newCDPSession(page);
await bench('CDPSession send', 500, () => s.send('Runtime.evaluate', { expression: '1' }));

await api.dispose();
await browser.close();

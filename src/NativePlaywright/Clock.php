<?php
namespace NativePlaywright;

/**
 * Fake time for pages (Playwright Clock), available as $context->clock() and $page->clock().
 *
 *   $page->clock()->install(['time' => '2024-02-02T08:00:00']);
 *   $page->goto('/');
 *   $page->clock()->pauseAt('2024-02-02T10:00:00');
 *   $page->clock()->fastForward('30:00');
 *   $page->clock()->runFor(2000);
 *
 * Times are a Unix timestamp in milliseconds (int/float), a date string, or a DateTimeInterface.
 * Durations are milliseconds or "mm:ss" / "hh:mm:ss" strings.
 * The state is replayed into every new document of the context.
 */
final class Clock
{
    /** @var list<array> operations, replayed into new documents */
    private array $log = [];
    private string $scriptId = '';

    public function __construct(private BrowserContext $context)
    {
    }

    /** @internal */
    public static function toMillis(int|float|string|\DateTimeInterface $t): float
    {
        if ($t instanceof \DateTimeInterface) {
            return (float)$t->format('U.u') * 1000;
        }
        if (is_int($t) || is_float($t)) {
            return (float)$t;
        }
        $ts = strtotime($t);
        if ($ts === false) {
            throw new Exception("Invalid time: $t");
        }
        // keep milliseconds of ISO strings
        $ms = preg_match('/\.(\d{1,3})/', $t, $m) === 1 ? (int)str_pad($m[1], 3, '0') : 0;
        return (float)$ts * 1000 + $ms;
    }

    /** @internal */
    public static function toDuration(int|float|string $d): float
    {
        if (is_int($d) || is_float($d)) {
            return (float)$d;
        }
        $parts = array_map('floatval', explode(':', $d));
        $ms = 0.0;
        foreach ($parts as $p) {
            $ms = $ms * 60 + $p;
        }
        return $ms * 1000;
    }

    private function run(string $op, mixed $arg = null): void
    {
        $this->log[] = [$op, $arg];
        $this->context->installClockScript(self::SCRIPT . "\n__pwliteClock.replay(" . Locator::js($this->log) . ');');
        foreach ($this->context->pages() as $page) {
            foreach ($page->frames() as $f) {
                try {
                    $f->evaluate('(c) => { ' . self::SCRIPT . '; return __pwliteClock.apply(c[0], c[1]); }', [$op, $arg]);
                } catch (Exception $e) {
                }
            }
        }
    }

    /** Install fake timers. options: time (start time, default now). Time keeps flowing until pauseAt(). */
    public function install(array $options = []): void
    {
        $this->run('install', isset($options['time']) ? self::toMillis($options['time']) : null);
    }

    /** Jump forward, firing each due timer at most once. */
    public function fastForward(int|float|string $ticks): void
    {
        $this->run('fastForward', self::toDuration($ticks));
    }

    /** Advance time, firing every timer that comes due (in order, including ones scheduled meanwhile). */
    public function runFor(int|float|string $ticks): void
    {
        $this->run('runFor', self::toDuration($ticks));
    }

    /** Jump to $time firing due timers, then stop time. */
    public function pauseAt(int|float|string|\DateTimeInterface $time): void
    {
        $this->run('pauseAt', self::toMillis($time));
    }

    /** Let time flow again after pauseAt(). */
    public function resume(): void
    {
        $this->run('resume');
    }

    /** Date.now() and new Date() always return $time; timers keep running. */
    public function setFixedTime(int|float|string|\DateTimeInterface $time): void
    {
        $this->run('setFixedTime', self::toMillis($time));
    }

    /** Change the current time without firing timers. */
    public function setSystemTime(int|float|string|\DateTimeInterface $time): void
    {
        $this->run('setSystemTime', self::toMillis($time));
    }

    /** @internal fake-timer implementation injected into pages */
    public const SCRIPT = <<<'JS'
if (!globalThis.__pwliteClock) (() => {
  const RealDate = Date, realNow = () => RealDate.now();
  const real = { setTimeout, clearTimeout, setInterval, clearInterval,
    raf: globalThis.requestAnimationFrame, caf: globalThis.cancelAnimationFrame,
    perfNow: performance.now.bind(performance) };
  let installed = false, fixed = null, paused = false, base = realNow(), wallAtBase = realNow(), origin = base;
  const timers = new Map(); let seq = 1, wake = null;
  const now = () => fixed !== null ? fixed : base + (paused ? 0 : realNow() - wallAtBase);
  const setNow = t => { base = t; wallAtBase = realNow(); };
  function add(fn, delay, args, interval, raf) {
    const id = seq++; delay = Math.max(0, +delay || 0);
    timers.set(id, { id, fn, args, at: now() + delay, interval: interval ? Math.max(1, delay) : 0, raf });
    schedule(); return id;
  }
  function next(limit) {
    let best = null;
    for (const t of timers.values()) if (t.at <= limit && (!best || t.at < best.at || (t.at === best.at && t.id < best.id))) best = t;
    return best;
  }
  function fire(t) {
    if (t.interval) t.at += t.interval; else timers.delete(t.id);
    try { typeof t.fn === 'function' ? t.fn.apply(globalThis, t.raf ? [now() - origin] : t.args) : (0, eval)(String(t.fn)); } catch (e) { real.setTimeout(() => { throw e; }); }
  }
  function schedule() {
    if (wake) { real.clearTimeout(wake); wake = null; }
    if (!installed || paused || !timers.size) return;
    const t = next(Infinity);
    wake = real.setTimeout(() => { wake = null; let n; while ((n = next(now()))) fire(n); schedule(); }, Math.max(0, t.at - now()));
  }
  function advance(ms, every) {
    const target = now() + ms; const wasPaused = paused; paused = true;
    if (every) { let n; while ((n = next(target))) { setNow(n.at); fire(n); } }
    else { const due = [...timers.values()].filter(t => t.at <= target).sort((a, b) => a.at - b.at || a.id - b.id); for (const t of due) if (timers.has(t.id)) { setNow(Math.max(now(), t.at)); fire(t); } }
    setNow(target); paused = wasPaused; schedule();
  }
  function install(time) {
    if (installed) return; installed = true;
    if (time != null) setNow(time); origin = now();
    class FakeDate extends RealDate {
      constructor(...a) { if (!a.length) super(now()); else super(...a); }
      static now() { return Math.floor(now()); }
    }
    FakeDate.parse = RealDate.parse; FakeDate.UTC = RealDate.UTC;
    globalThis.Date = FakeDate;
    globalThis.setTimeout = (fn, d, ...a) => add(fn, d, a, false);
    globalThis.setInterval = (fn, d, ...a) => add(fn, d, a, true);
    globalThis.clearTimeout = globalThis.clearInterval = id => { timers.delete(id); schedule(); };
    if (real.raf) { globalThis.requestAnimationFrame = fn => add(fn, 16, [], false, true); globalThis.cancelAnimationFrame = id => timers.delete(id); }
    performance.now = () => now() - origin;
  }
  globalThis.__pwliteClock = {
    apply(op, arg) {
      switch (op) {
        case 'install': install(arg); break;
        case 'fastForward': if (!installed) install(); advance(arg, false); break;
        case 'runFor': if (!installed) install(); advance(arg, true); break;
        case 'pauseAt': if (!installed) install(); advance(Math.max(0, arg - now()), false); setNow(arg); paused = true; schedule(); break;
        case 'resume': paused = false; setNow(now()); schedule(); break;
        case 'setFixedTime': fixed = arg; if (!installed) { const D = RealDate; globalThis.Date = class extends D { constructor(...a) { if (!a.length) super(fixed); else super(...a); } static now() { return fixed; } }; } break;
        case 'setSystemTime': fixed = null; setNow(arg); schedule(); break;
      }
      return true;
    },
    // a new document: rebuild the state; timers of the previous document are gone, so only time matters
    replay(log) {
      for (const [op, arg] of log) {
        if (op === 'install' || op === 'setFixedTime' || op === 'setSystemTime') this.apply(op, arg);
        else if (op === 'pauseAt') { if (!installed) install(); setNow(arg); paused = true; }
        else if (op === 'resume') this.apply('resume');
        else if (op === 'fastForward' || op === 'runFor') setNow(now() + arg);
      }
    },
  };
})();
JS;
}

<?php
namespace NativePlaywright;

/**
 * Playwright tracing ($context->tracing()): writes a trace.zip for Playwright's Trace Viewer
 * (npx playwright show-trace trace.zip, or https://trace.playwright.dev).
 *
 *   $context->tracing()->start(['screenshots' => true, 'snapshots' => true]);
 *   ... test ...
 *   $context->tracing()->stop(['path' => 'trace.zip']);
 *
 * Records actions (with errors), expect() steps, groups, screencast frames, DOM snapshots before/after
 * actions, console messages and network traffic. Needs the zip extension to write the archive.
 */
final class Tracing
{
    private const VERSION = 8;

    private bool $started = false;
    private bool $recording = false;
    private array $options = [];
    /** @var list<array> */
    private array $events = [];
    /** @var list<array> */
    private array $network = [];
    /** @var array<string, string> sha1 name => bytes, or a file path when tracesDir is set */
    private array $resources = [];
    private string $spool = '';
    /** @var array<int, array{0:Page,1:int}> page object id => [page, screencast consumer] */
    private array $screencasts = [];
    private int $callSeq = 0;
    private int $depth = 0;
    /** @var list<string> */
    private array $groups = [];
    private ?Har $har = null;
    public int $pending = 0;

    public function __construct(private BrowserContext $context)
    {
    }

    /** @internal */
    public static function now(): float
    {
        return hrtime(true) / 1e6;
    }

    /** @internal */
    public static function pageId(Page $page): string
    {
        return 'page@' . spl_object_id($page);
    }

    public function isRecording(): bool
    {
        return $this->recording;
    }

    /** options: name, title, screenshots (bool), snapshots (bool), sources (accepted, ignored) */
    public function start(array $options = []): void
    {
        if ($this->started) {
            throw new Exception('tracing.start: Tracing has been already started');
        }
        if (!class_exists('ZipArchive')) {
            throw new Exception('tracing.start: writing traces needs the zip extension');
        }
        $this->started = true;
        $this->options = $options;
        $this->startChunk(['title' => $options['title'] ?? null, 'name' => $options['name'] ?? null]);
    }

    /** Start a new chunk (one trace file per chunk) without restarting tracing. options: name, title */
    public function startChunk(array $options = []): void
    {
        if (!$this->started) {
            throw new Exception('tracing.startChunk: Must start tracing before starting a new chunk');
        }
        if ($this->recording) {
            throw new Exception('tracing.startChunk: Tracing chunk is already started');
        }
        $this->recording = true;
        $this->events = [];
        $this->network = [];
        $this->resources = [];
        $this->callSeq = 0;
        $this->har = new Har(['path' => 'trace.network', 'content' => 'attach'], $this->context->baseURL());
        $dir = (string)($this->context->browser()->launchOption('tracesDir') ?? '');
        $this->spool = '';
        if ($dir !== '') {
            $this->spool = rtrim($dir, '/') . '/resources-' . bin2hex(random_bytes(6));
            mkdir($this->spool, 0777, true);
        }
        $o = $this->context->options();
        $vp = array_key_exists('viewport', $o) ? $o['viewport'] : ['width' => 1280, 'height' => 720];
        $this->events[] = [
            'version' => self::VERSION,
            'type' => 'context-options',
            'origin' => 'library',
            'browserName' => 'chromium',
            'platform' => PHP_OS_FAMILY === 'Darwin' ? 'darwin' : (PHP_OS_FAMILY === 'Windows' ? 'win32' : 'linux'),
            'wallTime' => microtime(true) * 1000,
            'monotonicTime' => self::now(),
            'title' => $options['title'] ?? $this->options['title'] ?? null,
            'options' => array_filter([
                'viewport' => $vp,
                'deviceScaleFactor' => $o['deviceScaleFactor'] ?? null,
                'isMobile' => $o['isMobile'] ?? null,
                'userAgent' => $o['userAgent'] ?? $this->context->browser()->defaultUserAgent(),
                'baseURL' => $o['baseURL'] ?? null,
            ], static fn($v) => $v !== null),
            'sdkLanguage' => 'javascript',
            'testIdAttributeName' => Locator::$testIdAttribute,
            'contextId' => 'context@' . spl_object_id($this->context),
        ];
        if (!empty($this->options['screenshots'])) {
            foreach ($this->context->pages() as $p) {
                $this->startScreencast($p);
            }
        }
    }

    /** @internal a page was created in the context */
    public function pageAdded(Page $page): void
    {
        if ($this->recording && !empty($this->options['screenshots'])) {
            $this->startScreencast($page);
        }
    }

    private function startScreencast(Page $page): void
    {
        $key = spl_object_id($page);
        if (isset($this->screencasts[$key]) || $page->isClosed()) {
            return;
        }
        $self = $this;
        $id = $page->addScreencastConsumer(static function (string $jpeg, float $ts) use ($self, $page): void {
            $self->onFrame($page, $jpeg, $ts);
        }, ['maxWidth' => 800, 'maxHeight' => 800, 'quality' => 90]);
        $this->screencasts[$key] = [$page, $id];
    }

    /** @internal */
    public function onFrame(Page $page, string $jpeg, float $ts): void
    {
        if (!$this->recording) {
            return;
        }
        $sha1 = sha1($jpeg) . '.jpeg';
        $this->addResource($sha1, $jpeg);
        $size = @getimagesizefromstring($jpeg);
        $this->events[] = [
            'type' => 'screencast-frame',
            'pageId' => self::pageId($page),
            'sha1' => $sha1,
            'width' => (int)($size[0] ?? 0),
            'height' => (int)($size[1] ?? 0),
            'timestamp' => self::now(),
            'frameSwapWallTime' => $ts * 1000,
        ];
    }

    /** @internal */
    public function onConsole(Page $page, ConsoleMessage $m): void
    {
        if (!$this->recording) {
            return;
        }
        $this->events[] = [
            'type' => 'console',
            'time' => self::now(),
            'pageId' => self::pageId($page),
            'messageType' => $m->type(),
            'text' => $m->text(),
            'args' => array_map(static fn($v): array => ['preview' => is_scalar($v) ? (string)$v : (string)json_encode($v), 'value' => $v], $m->values()),
            'location' => $m->location(),
        ];
    }

    /** @internal called (in a background coroutine) for every finished request */
    public function onRequestFinished(Page $page, Request $req): void
    {
        if (!$this->recording || $this->har === null) {
            return;
        }
        $entry = $this->har->buildEntry($page, $req);
        if ($entry === null) {
            return;
        }
        foreach ($this->har->takeAttachments() as $file => $body) {
            $this->addResource($file, $body);
        }
        if (isset($entry['response']['content']['_file'])) {
            $entry['response']['content']['_sha1'] = $entry['response']['content']['_file'];
            unset($entry['response']['content']['_file']);
        }
        $entry['_frameref'] = $req->frameId();
        $entry['_monotonicTime'] = self::now();
        $entry['pageref'] = self::pageId($page);
        $this->network[] = ['type' => 'resource-snapshot', 'snapshot' => $entry];
    }

    /** Keep a resource in memory, or on disk under tracesDir. */
    private function addResource(string $name, string $bytes): void
    {
        if ($this->spool === '') {
            $this->resources[$name] = $bytes;
            return;
        }
        $path = $this->spool . '/' . $name;
        if (!is_file($path)) {
            file_put_contents($path, $bytes);
        }
        $this->resources[$name] = $path;
    }

    private function snapshot(Page $page, string $name, string $callId): void
    {
        try {
            $s = $page->mainFrame()->utilValue(self::SNAPSHOT_JS);
        } catch (\Throwable $e) {
            return;
        }
        if (!is_array($s)) {
            return;
        }
        $this->events[] = ['type' => 'frame-snapshot', 'snapshot' => [
            'snapshotName' => $name,
            'callId' => $callId,
            'pageId' => self::pageId($page),
            'frameId' => $page->mainFrame()->id,
            'frameUrl' => (string)$s['url'],
            'timestamp' => self::now(),
            'wallTime' => microtime(true) * 1000,
            'collectionTime' => 0,
            'doctype' => (string)$s['doctype'],
            'html' => $s['html'],
            'resourceOverrides' => [],
            'viewport' => $s['viewport'],
            'isMainFrame' => true,
        ]];
    }

    /**
     * @internal record an API call as a trace action (only the outermost call; nested ones are part of it).
     * @template T
     * @param \Closure(): T $fn
     * @return T
     */
    public function action(?Page $page, string $class, string $method, array $params, string $title, \Closure $fn): mixed
    {
        if (!$this->recording || $this->depth > 0) {
            return $fn();
        }
        $this->depth++;
        $callId = 'call@' . (++$this->callSeq);
        $snap = !empty($this->options['snapshots']) && $page !== null && !$page->isClosed();
        $before = ['type' => 'before', 'callId' => $callId, 'startTime' => self::now(), 'class' => $class, 'method' => $method,
            'params' => (object)$params, 'apiName' => $title, 'title' => $title];
        if ($page !== null) {
            $before['pageId'] = self::pageId($page);
        }
        if ($this->groups !== []) {
            $before['parentId'] = $this->groups[count($this->groups) - 1];
        }
        if ($snap) {
            $before['beforeSnapshot'] = 'before@' . $callId;
        }
        // the action event must precede its snapshots (the viewer resolves snapshot phases in order)
        $this->events[] = $before;
        if ($snap) {
            $this->snapshot($page, 'before@' . $callId, $callId);
        }
        $after = ['type' => 'after', 'callId' => $callId];
        try {
            $result = $fn();
            return $result;
        } catch (\Throwable $e) {
            $after['error'] = ['name' => (new \ReflectionClass($e))->getShortName(), 'message' => $e->getMessage()];
            throw $e;
        } finally {
            $afterSnap = $snap && !$page->isClosed();
            if ($afterSnap) {
                $after['afterSnapshot'] = 'after@' . $callId;
            }
            $after['endTime'] = self::now();
            $this->events[] = $after;
            if ($afterSnap) {
                $this->snapshot($page, 'after@' . $callId, $callId);
            }
            $this->depth--;
        }
    }

    /** Group the following actions under $name in the trace viewer (until groupEnd()). */
    public function group(string $name, array $options = []): void
    {
        if (!$this->recording) {
            return;
        }
        $callId = 'call@' . (++$this->callSeq);
        $ev = ['type' => 'before', 'callId' => $callId, 'startTime' => self::now(), 'class' => 'Tracing', 'method' => 'tracingGroup',
            'params' => (object)['name' => $name], 'apiName' => $name, 'title' => $name];
        if ($this->groups !== []) {
            $ev['parentId'] = $this->groups[count($this->groups) - 1];
        }
        $this->events[] = $ev;
        $this->groups[] = $callId;
    }

    public function groupEnd(): void
    {
        if (!$this->recording || $this->groups === []) {
            return;
        }
        $callId = array_pop($this->groups);
        $this->events[] = ['type' => 'after', 'callId' => $callId, 'endTime' => self::now()];
    }

    /** Finish the current chunk. options: path (trace.zip to write) */
    public function stopChunk(array $options = []): void
    {
        if (!$this->recording) {
            throw new Exception('tracing.stopChunk: Must start tracing before stopping');
        }
        $deadline = microtime(true) + 10;
        while ($this->pending > 0 && microtime(true) < $deadline) {
            $this->context->transportSleep(0.01);
        }
        while ($this->groups !== []) {
            $this->groupEnd();
        }
        foreach ($this->screencasts as [$page, $id]) {
            $page->removeScreencastConsumer($id);
        }
        $this->screencasts = [];
        $this->recording = false;
        if (isset($options['path'])) {
            $this->write((string)$options['path']);
        }
        $this->events = [];
        $this->network = [];
        $this->resources = [];
    }

    /** Stop tracing. options: path (trace.zip to write) */
    public function stop(array $options = []): void
    {
        if (!$this->started) {
            throw new Exception('tracing.stop: Must start tracing before stopping');
        }
        if ($this->recording) {
            $this->stopChunk($options);
        }
        $this->started = false;
    }

    private function write(string $path): void
    {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION;
        $trace = implode("\n", array_map(static fn(array $e): string => (string)json_encode($e, $flags), $this->events)) . "\n";
        $net = implode("\n", array_map(static fn(array $e): string => (string)json_encode($e, $flags), $this->network)) . ($this->network === [] ? '' : "\n");
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new Exception("Cannot write $path");
        }
        $zip->addFromString('trace.trace', $trace);
        $zip->addFromString('trace.network', $net);
        foreach ($this->resources as $name => $bytes) {
            $this->spool !== '' ? $zip->addFile($bytes, 'resources/' . $name) : $zip->addFromString('resources/' . $name, $bytes);
        }
        $zip->close();
        if ($this->spool !== '') {
            foreach ($this->resources as $path) {
                @unlink($path);
            }
            @rmdir($this->spool);
        }
    }

    /** DOM -> Playwright snapshot tree ([tag, attrs, ...children] / text), run in the utility world. */
    private const SNAPSHOT_JS = <<<'JS'
(() => {
  const ser = n => {
    if (n.nodeType === 3) return n.nodeValue;
    if (n.nodeType !== 1) return null;
    const tag = n.nodeName;
    if (tag === 'SCRIPT' || tag === 'NOSCRIPT' || n.hasAttribute('data-pwlite-highlight')) return null;
    const attrs = {};
    for (const a of n.attributes) attrs[a.name] = a.value;
    if (tag === 'INPUT' || tag === 'TEXTAREA') attrs.__playwright_value_ = n.value;
    if ((tag === 'INPUT') && n.checked) attrs.__playwright_checked_ = 'true';
    if (tag === 'OPTION' && n.selected) attrs.__playwright_selected_ = 'true';
    if (n.scrollTop) attrs.__playwright_scroll_top_ = String(n.scrollTop);
    if (n.scrollLeft) attrs.__playwright_scroll_left_ = String(n.scrollLeft);
    const out = [tag, attrs];
    for (const c of n.childNodes) { const s = ser(c); if (s !== null) out.push(s); }
    return out;
  };
  return { html: ser(document.documentElement), doctype: document.doctype ? document.doctype.name : '',
    viewport: { width: innerWidth, height: innerHeight }, url: location.href };
})()
JS;
}

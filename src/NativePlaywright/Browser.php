<?php
namespace NativePlaywright;

final class Browser
{
    use EventEmitter;

    /** @var array<string, BrowserContext> */
    private array $contexts = [];
    /** @var array<string, Page> targetId => Page (initialized) */
    private array $pages = [];
    /** @var array<string, Page> sessionId => Page */
    private array $sessions = [];
    /** @var array<string, Waiter> targetId => waiter for newPage() */
    private array $pageWaiters = [];
    /** @var array<string, Download> */
    private array $downloads = [];
    private bool $closed = false;
    private string $userAgent = '';
    private string $version = '';
    private ?BrowserContext $defaultContext = null;
    /** @var array<string, array{0:Worker,1:BrowserContext}> */
    private array $serviceWorkers = [];
    private ?Waiter $tracingDone = null;
    private string $tracingPath = '';

    public function __construct(private Transport $t, private CdpConnection $conn, private array $launchOptions)
    {
        $self = $this;
        $t->on('', static function (string $method, array $params) use ($self): void {
            $self->onProtocolEvent($method, $params);
        });
        $t->onClose(static function () use ($self): void {
            $self->didDisconnect();
        });
    }

    /** Same as Playwright::chromium()->launch($options). */
    public static function launch(array $options = []): Browser
    {
        return (new BrowserType())->launch($options);
    }

    /** @internal */
    public function initialize(float $timeout): void
    {
        $r = $this->t->callMany([
            ['Browser.getVersion'],
            ['Target.setAutoAttach', ['autoAttach' => true, 'waitForDebuggerOnStart' => true, 'flatten' => true]],
        ]);
        $this->version = (string)$r[0]['product'];
        $this->userAgent = str_replace('HeadlessChrome', 'Chrome', (string)$r[0]['userAgent']);
    }

    protected function transport(): Transport
    {
        return $this->t;
    }

    protected function defaultTimeout(): float
    {
        return 30.0;
    }

    /** @internal */
    public function launchOption(string $name): mixed
    {
        return $this->launchOptions[$name] ?? null;
    }

    /** @internal */
    public function slowMo(): float
    {
        return (float)($this->launchOptions['slowMo'] ?? 0);
    }

    /** @internal */
    public function defaultUserAgent(): string
    {
        return $this->userAgent;
    }

    /** @internal Raw CDP call on the browser session. */
    public function send(string $method, array $params = []): array
    {
        return $this->t->call($method, $params, '', 30.0);
    }

    /** @internal */
    public function connection(): CdpConnection
    {
        return $this->conn;
    }

    public function pid(): int
    {
        return $this->conn->pid();
    }

    public function version(): string
    {
        $p = strpos($this->version, '/');
        return $p === false ? $this->version : substr($this->version, $p + 1);
    }

    public function browserType(): BrowserType
    {
        return new BrowserType();
    }

    public function isConnected(): bool
    {
        return !$this->closed && !$this->t->isClosed();
    }

    /** @return list<BrowserContext> */
    public function contexts(): array
    {
        $out = array_values($this->contexts);
        if ($this->defaultContext !== null) {
            array_unshift($out, $this->defaultContext);
        }
        return $out;
    }

    public function newContext(array $options = []): BrowserContext
    {
        $p = ['disposeOnDetach' => true];
        if (isset($options['proxy']['server'])) {
            $p['proxyServer'] = (string)$options['proxy']['server'];
            if (isset($options['proxy']['bypass'])) {
                $p['proxyBypassList'] = (string)$options['proxy']['bypass'];
            }
        }
        $r = $this->send('Target.createBrowserContext', $p);
        $ctx = new BrowserContext($this, $this->t, (string)$r['browserContextId'], $options);
        $this->contexts[$ctx->id()] = $ctx;
        $ctx->initialize();
        return $ctx;
    }

    /** New page in its own new context (closed together with the page). */
    public function newPage(array $options = []): Page
    {
        $ctx = $this->newContext($options);
        $page = $ctx->newPage();
        $ctx->setOwner($page);
        return $page;
    }

    /** @internal after connectOverCDP: wait until the pages that already existed are attached */
    public function waitForExistingPages(float $timeout): void
    {
        $infos = (array)($this->send('Target.getTargets')['targetInfos'] ?? []);
        $want = count(array_filter($infos, static fn(array $i): bool => ($i['type'] ?? '') === 'page'));
        $deadline = microtime(true) + $timeout;
        while (count($this->pages) < $want && microtime(true) < $deadline) {
            $this->t->sleep(0.02);
        }
    }

    /** @internal */
    public function useDefaultContext(array $options): BrowserContext
    {
        $this->defaultContext = new BrowserContext($this, $this->t, '', $options, true);
        $this->defaultContext->initialize();
        return $this->defaultContext;
    }

    /** @internal */
    public function createPage(BrowserContext $ctx): Page
    {
        $p = ['url' => 'about:blank'];
        if ($ctx->id() !== '') {
            $p['browserContextId'] = $ctx->id();
        }
        $r = $this->send('Target.createTarget', $p);
        $tid = (string)$r['targetId'];
        if (isset($this->pages[$tid])) {
            return $this->pages[$tid];
        }
        $w = $this->t->newWaiter();
        $this->pageWaiters[$tid] = $w;
        try {
            return $this->t->await($w, $ctx->defaultTimeoutMs() / 1000, 'browserContext.newPage');
        } finally {
            unset($this->pageWaiters[$tid]);
        }
    }

    /** @internal */
    public function contextClosed(BrowserContext $ctx): void
    {
        unset($this->contexts[$ctx->id()]);
    }

    // ------------------------------------------------------------ protocol events

    /** @internal */
    public function onProtocolEvent(string $method, array $p): void
    {
        switch ($method) {
            case 'Target.attachedToTarget':
                $info = (array)$p['targetInfo'];
                $sid = (string)$p['sessionId'];
                $self = $this;
                if (($info['type'] ?? '') === 'page') {
                    $this->t->async(static function () use ($self, $sid, $info): void {
                        $self->attachPage($sid, $info);
                    });
                } elseif (($info['type'] ?? '') === 'service_worker') {
                    $ctx = $this->contexts[(string)($info['browserContextId'] ?? '')] ?? $this->defaultContext;
                    $w = new Worker($this->t, $sid, (string)($info['url'] ?? ''), 30.0);
                    if ($ctx !== null) {
                        $this->serviceWorkers[$sid] = [$w, $ctx];
                    }
                    $this->t->async(static function () use ($w, $ctx): void {
                        $w->initialize();
                        $ctx?->addServiceWorker($w);
                    });
                } else {
                    // shared workers, other targets: let them run
                    $t = $this->t;
                    $this->t->async(static function () use ($t, $sid): void {
                        try {
                            $t->call('Runtime.runIfWaitingForDebugger', [], $sid, 10.0);
                        } catch (Exception $e) {
                        }
                    });
                }
                break;
            case 'Target.detachedFromTarget':
                $sid = (string)$p['sessionId'];
                $page = $this->sessions[$sid] ?? null;
                if ($page !== null) {
                    unset($this->sessions[$sid], $this->pages[$page->targetId]);
                    $page->didClose();
                }
                $sw = $this->serviceWorkers[$sid] ?? null;
                if ($sw !== null) {
                    unset($this->serviceWorkers[$sid]);
                    $sw[1]->removeServiceWorker($sw[0]);
                    $sw[0]->didClose();
                }
                $this->t->offSession($sid);
                break;
            case 'Tracing.tracingComplete':
                $this->tracingDone?->resolve((string)($p['stream'] ?? ''));
                break;
            case 'Browser.downloadWillBegin':
                $page = $this->pageForFrame((string)$p['frameId']);
                if ($page !== null) {
                    $d = new Download($page, $page->context(), (string)$p['guid'], (string)$p['url'], (string)$p['suggestedFilename'], $page->context()->downloadDir());
                    $this->downloads[(string)$p['guid']] = $d;
                    $page->emitDownload($d, (string)$p['frameId']);
                }
                break;
            case 'Browser.downloadProgress':
                $d = $this->downloads[(string)$p['guid']] ?? null;
                if ($d !== null) {
                    $d->state = (string)$p['state'];
                    $d->receivedBytes = (int)($p['receivedBytes'] ?? 0);
                    $d->totalBytes = (int)($p['totalBytes'] ?? 0);
                    if ($d->state !== 'inProgress') {
                        unset($this->downloads[(string)$p['guid']]);
                        $d->page()->poke();
                    }
                }
                break;
        }
    }

    private function pageForFrame(string $frameId): ?Page
    {
        foreach ($this->pages as $page) {
            if ($page->frameById($frameId) !== null) {
                return $page;
            }
        }
        return null;
    }

    /** @internal */
    public function attachPage(string $sid, array $info): void
    {
        $cid = (string)($info['browserContextId'] ?? '');
        $ctx = $this->contexts[$cid] ?? $this->defaultContext;
        $tid = (string)$info['targetId'];
        if ($ctx === null) {
            try {
                $this->t->call('Runtime.runIfWaitingForDebugger', [], $sid, 10.0);
            } catch (Exception $e) {
            }
            return;
        }
        $page = new Page($this, $ctx, $this->t, $sid, $tid);
        $this->sessions[$sid] = $page;
        try {
            $page->initialize();
        } catch (Exception $e) {
            unset($this->sessions[$sid]);
            $w = $this->pageWaiters[$tid] ?? null;
            if ($w !== null) {
                $w->reject($e);
            }
            return;
        }
        $this->pages[$tid] = $page;
        $rv = $ctx->options()['recordVideo'] ?? null;
        if (is_array($rv) && isset($rv['dir'])) {
            try {
                $page->startVideo($rv);
            } catch (Exception $e) {
                trigger_error('native_playwright: ' . $e->getMessage(), E_USER_WARNING);
            }
        }
        $opener = $this->pages[(string)($info['openerId'] ?? '')] ?? null;
        $page->setOpener($opener);
        $ctx->activeTracing()?->pageAdded($page);
        $ctx->didCreatePage($page);
        if ($opener !== null) {
            $opener->emitPopup($page);
        }
        $w = $this->pageWaiters[$tid] ?? null;
        if ($w !== null) {
            $w->resolve($page);
        }
    }

    // ------------------------------------------------------------ close

    /** @internal */
    public function didDisconnect(): void
    {
        if ($this->closed) {
            return;
        }
        $this->closed = true;
        foreach ($this->pages as $p) {
            $p->didClose();
        }
        $this->pages = [];
        $this->sessions = [];
        $this->pageWaiters = [];
        $this->downloads = [];
        $this->emit('disconnected', $this);
        $this->contexts = [];
    }

    public function close(): void
    {
        if ($this->closed && $this->t->isClosed()) {
            return;
        }
        foreach ($this->contexts as $ctx) {
            if (!$ctx->isClosed()) {
                try {
                    $ctx->close();
                } catch (Exception $e) {
                }
            }
        }
        $this->t->close();
        $this->didDisconnect();
    }

    /**
     * Start a Chromium performance trace (open it in Chrome DevTools > Performance).
     * options: path (write the trace there on stop), screenshots (bool), categories (list<string>)
     */
    public function startTracing(?Page $page = null, array $options = []): void
    {
        if ($this->tracingDone !== null) {
            throw new Exception('Cannot start recording trace while already recording trace.');
        }
        $categories = (array)($options['categories'] ?? ['-*', 'devtools.timeline', 'v8.execute', 'disabled-by-default-devtools.timeline',
            'disabled-by-default-devtools.timeline.frame', 'toplevel', 'blink.console', 'blink.user_timing', 'latencyInfo',
            'disabled-by-default-devtools.timeline.stack', 'disabled-by-default-v8.cpu_profiler']);
        if (!empty($options['screenshots'])) {
            $categories[] = 'disabled-by-default-devtools.screenshot';
        }
        $this->tracingPath = (string)($options['path'] ?? '');
        $this->tracingDone = $this->t->newWaiter();
        $this->send('Tracing.start', ['transferMode' => 'ReturnAsStream', 'traceConfig' => ['includedCategories' => array_values(array_filter($categories, static fn($c) => $c !== '-*')),
            'excludedCategories' => in_array('-*', $categories, true) ? ['*'] : []]]);
    }

    /** Stop the trace; returns the trace JSON (and writes it to the path given to startTracing()). */
    public function stopTracing(): string
    {
        $w = $this->tracingDone;
        if ($w === null) {
            throw new Exception('Tracing is not started');
        }
        $this->send('Tracing.end');
        try {
            $stream = (string)$this->t->await($w, 60.0, 'browser.stopTracing');
        } finally {
            $this->tracingDone = null;
        }
        $data = '';
        while (true) {
            $r = $this->send('IO.read', ['handle' => $stream, 'size' => 1048576]);
            $chunk = (string)($r['data'] ?? '');
            $data .= !empty($r['base64Encoded']) ? (string)base64_decode($chunk) : $chunk;
            if (!empty($r['eof'])) {
                break;
            }
        }
        $this->send('IO.close', ['handle' => $stream]);
        if ($this->tracingPath !== '') {
            file_put_contents($this->tracingPath, $data);
        }
        return $data;
    }

    public function newBrowserCDPSession(): CDPSession
    {
        return new CDPSession($this->t, '', 30.0);
    }
}

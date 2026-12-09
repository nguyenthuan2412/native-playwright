<?php
namespace NativePlaywright;

final class Page
{
    use EventEmitter;

    public readonly Keyboard $keyboard;
    public readonly Mouse $mouse;
    public readonly Touchscreen $touchscreen;

    /** @var array<string, Frame> */
    private array $frames = [];
    private string $mainFrameId = '';
    /** @var array<string, Request> in-flight requests */
    private array $requests = [];
    /** @var array<string, Request> recent navigation requests by loaderId */
    private array $navRequests = [];
    /** @var list<RouteHandler> */
    private array $routes = [];
    /** @var array<string, \Closure> */
    private array $bindings = [];
    /** @var list<Waiter> woken on any state change */
    private array $pokes = [];
    /** @var array<string, int> frameId => sequence number of a navigation requested in this tab and not yet settled */
    private array $pendingNavs = [];
    private int $navSeq = 0;
    /** @var list<ConsoleMessage> */
    private array $consoleLog = [];
    /** @var list<JSError> */
    private array $errorLog = [];
    /** @var list<Request> */
    private array $requestLog = [];
    /** @var list<array{0:Locator,1:\Closure,2:bool,3:int,4:int}> locator, handler, noWaitAfter, times, count */
    private array $locatorHandlers = [];
    private bool $runningLocatorHandler = false;
    /** @var array<string, Worker> sessionId => dedicated worker */
    private array $workers = [];
    /** @var array<string, WebSocket> requestId => socket */
    private array $sockets = [];
    /** @var list<array{0:string|\Closure,1:\Closure}> */
    private array $wsRoutes = [];
    /** @var array<string, WebSocketRoute> "frameId:id" => route */
    private array $wsRouted = [];
    /** @var array<string, int> out-of-process iframe sessions => listener id */
    private array $childSessions = [];
    /** @var list<string> page-level init scripts (re-applied to iframe sessions) */
    private array $pageInitScripts = [];
    /** @var array<string, string> session => identifier of the clock init script */
    private array $clockScriptIds = [];
    private bool $closed = false;
    private bool $fetchEnabled = false;
    private bool $fileChooserIntercepted = false;
    private ?float $defaultTimeout = null;
    private ?float $defaultNavigationTimeout = null;
    private ?array $viewport = null;
    private array $extraHeaders = [];
    private array $media = [];
    private int $listenerId = 0;
    private ?Page $opener = null;

    public function __construct(
        private Browser $browser,
        private BrowserContext $context,
        private Transport $t,
        public readonly string $sessionId,
        public readonly string $targetId,
    ) {
        $this->keyboard = new Keyboard($this);
        $this->mouse = new Mouse($this, $this->keyboard);
        $this->touchscreen = new Touchscreen($this, $this->keyboard);
        $self = $this;
        $this->listenerId = $t->on($sessionId, static function (string $method, array $params) use ($self, $sessionId): void {
            $self->onProtocolEvent($method, $params, $sessionId);
        });
    }

    protected function transport(): Transport
    {
        return $this->t;
    }

    protected function defaultTimeout(): float
    {
        return $this->timeoutSeconds([]);
    }

    // ------------------------------------------------------------ plumbing

    /** @internal raw CDP on this target; use newCDPSession() */
    public function send(string $method, array $params = [], ?float $timeout = null): array
    {
        return $this->t->call($method, $params, $this->sessionId, $timeout ?? $this->timeoutSeconds([]));
    }

    /** @internal send on a specific session (out-of-process iframes have their own) */
    public function sendOn(string $session, string $method, array $params = [], ?float $timeout = null): array
    {
        return $this->t->call($method, $params, $session !== '' ? $session : $this->sessionId, $timeout ?? $this->timeoutSeconds([]));
    }

    /** @internal @param list<array{0:string,1?:array}> $calls */
    public function sendMany(array $calls): array
    {
        return $this->t->callMany($calls, $this->sessionId);
    }

    /** @internal */
    public function releaseObject(string $objectId, string $session = ''): void
    {
        // no round trip: nothing depends on the result, and a stale id only makes Chromium reply with an error
        $this->t->notify('Runtime.releaseObject', ['objectId' => $objectId], $session !== '' ? $session : $this->sessionId);
    }

    /** @internal pipelined calls on a specific session */
    public function sendManyOn(string $session, array $calls, bool $ignoreErrors = false): array
    {
        return $this->t->callMany($calls, $session !== '' ? $session : $this->sessionId, $ignoreErrors);
    }

    /** @internal */
    public function callOn(string $objectId, string $fn): mixed
    {
        return $this->callFunction($fn, [], $objectId);
    }

    /** @internal Runtime.callFunctionOn with returnByValue; target is $objectId or execution context $contextId. */
    public function callFunction(string $fn, array $args, string $objectId = '', int $contextId = 0, string $session = ''): mixed
    {
        $wrapped = 'async function (...a) { return (' . Util::SERIALIZER . ')(await (' . $fn . ').apply(this, a)); }';
        $p = ['functionDeclaration' => $wrapped, 'arguments' => $args, 'returnByValue' => true, 'awaitPromise' => true];
        if ($objectId !== '') {
            $p['objectId'] = $objectId;
        } else {
            $p['executionContextId'] = $contextId;
        }
        $r = $this->sendOn($session, 'Runtime.callFunctionOn', $p);
        if (isset($r['exceptionDetails'])) {
            $d = (array)$r['exceptionDetails'];
            throw new Exception('evaluate: ' . (string)($d['exception']['description'] ?? $d['text'] ?? 'error'));
        }
        return Util::remoteValue((array)$r['result']);
    }

    /**
     * @internal Call a user-supplied JS function. $lead handles are passed first (e.g. the element for
     * locator.evaluate), then $arg, which may contain JSHandles anywhere inside arrays.
     * Returns a plain value, or a JSHandle when $returnHandle.
     * @param list<JSHandle> $lead
     */
    public function callUserFunction(string $js, mixed $arg, array $lead, string $objectId, int $contextId, bool $returnHandle, Frame $frame): mixed
    {
        $p = Util::userFunctionCall($js, $arg, $lead, $returnHandle);
        if ($objectId !== '') {
            $p['objectId'] = $objectId;
        } else {
            $p['executionContextId'] = $contextId;
        }
        $r = $this->sendOn($frame->session(), 'Runtime.callFunctionOn', $p);
        if (isset($r['exceptionDetails'])) {
            $d = (array)$r['exceptionDetails'];
            throw new Exception('evaluate: ' . (string)($d['exception']['description'] ?? $d['text'] ?? 'error'));
        }
        return $returnHandle ? $this->wrapHandle((array)$r['result'], $frame) : Util::remoteValue((array)$r['result']);
    }

    /** @internal CDP RemoteObject -> JSHandle / ElementHandle */
    public function wrapHandle(array $remote, Frame $frame): JSHandle
    {
        if (($remote['subtype'] ?? '') === 'node' && isset($remote['objectId'])) {
            return new ElementHandle($frame, $remote);
        }
        return new JSHandle($frame, $remote);
    }

    /** @internal Seconds; options['timeout'] in ms (0 = no timeout). */
    public function timeoutSeconds(array $options = []): float
    {
        if (isset($options['timeout'])) {
            return (float)$options['timeout'] / 1000;
        }
        return ($this->defaultTimeout ?? $this->context->defaultTimeoutMs()) / 1000;
    }

    /** @internal */
    public function navigationTimeoutSeconds(array $options = []): float
    {
        if (isset($options['timeout'])) {
            return (float)$options['timeout'] / 1000;
        }
        return ($this->defaultNavigationTimeout ?? $this->defaultTimeout ?? $this->context->defaultNavigationTimeoutMs()) / 1000;
    }

    public function setDefaultTimeout(float $ms): void
    {
        $this->defaultTimeout = $ms;
    }

    public function setDefaultNavigationTimeout(float $ms): void
    {
        $this->defaultNavigationTimeout = $ms;
    }

    /** @internal Wait until $cond() is true, re-checking on every page event. $timeout in seconds (0 = none). */
    public function waitForCondition(\Closure $cond, float $timeout, string $what): void
    {
        $deadline = $timeout > 0 ? microtime(true) + $timeout : 0.0;
        while (!$cond()) {
            if ($this->closed) {
                throw new Exception("$what: Target page, context or browser has been closed");
            }
            $left = 0.0;
            if ($deadline > 0) {
                $left = $deadline - microtime(true);
                if ($left <= 0) {
                    throw new TimeoutError(sprintf('%s: Timeout %dms exceeded.', $what, (int)round($timeout * 1000)));
                }
            }
            $w = $this->t->newWaiter();
            $this->pokes[] = $w;
            try {
                $this->t->await($w, $left, $what);
            } catch (TimeoutError $e) {
                if (!$cond()) {
                    throw new TimeoutError(sprintf('%s: Timeout %dms exceeded.', $what, (int)round($timeout * 1000)));
                }
            }
        }
    }

    /** @internal */
    public function poke(): void
    {
        if ($this->pokes === []) {
            return;
        }
        $ws = $this->pokes;
        $this->pokes = [];
        foreach ($ws as $w) {
            $w->resolve(true);
        }
    }

    /** @internal Hook after input actions (slowMo). */
    /** @internal sequence number of the last navigation request; pass it to afterAction() */
    public function navSeq(): int
    {
        return $this->navSeq;
    }

    /**
     * @internal Like Playwright: a navigation started by the action (link click, form submit, Enter...) must commit,
     * turn into a download, or be cancelled before the action returns. Skipped with options['noWaitAfter'].
     */
    public function afterAction(int $navSince = -1, array $options = []): void
    {
        if ($navSince >= 0 && empty($options['noWaitAfter'])) {
            // like Playwright's inputActionEpilogue: one round trip through the renderer so a navigation request
            // emitted by the input has arrived before we look
            try {
                $this->send('Page.enable');
            } catch (Exception $e) {
            }
        }
        if ($navSince >= 0 && empty($options['noWaitAfter']) && $this->pendingNavs !== []) {
            $pending = fn(): bool => $this->pendingNavs !== [] && max($this->pendingNavs) > $navSince && !$this->closed;
            if ($pending()) {
                try {
                    $this->waitForCondition(fn(): bool => !$pending(), $this->navigationTimeoutSeconds([]), 'waiting for scheduled navigations to finish');
                } catch (TimeoutError $e) {
                    $this->pendingNavs = []; // never block later actions on a navigation Chromium dropped
                    throw $e;
                }
            }
        }
        $slow = $this->browser->slowMo();
        if ($slow > 0) {
            $this->waitForTimeout($slow);
        }
    }

    // ------------------------------------------------------------ initialization

    /** @internal Called while the target is paused (waitForDebuggerOnStart). */
    public function initialize(?array $frameTree = null): void
    {
        $this->initializeSession($this->sessionId, false);
    }

    /** @internal set up a page session, or the session of an out-of-process iframe */
    private function initializeSession(string $sid, bool $child): void
    {
        $ctx = $this->context;
        $o = $ctx->options();
        $calls = [
            ['Page.enable'],
            ['Page.getFrameTree'],
            ['Page.setLifecycleEventsEnabled', ['enabled' => true]],
            ['Runtime.enable'],
            ['Network.enable', [
                'maxTotalBufferSize' => (int)($o['networkBufferSize'] ?? 16 * 1024 * 1024),
                'maxResourceBufferSize' => (int)($o['networkResourceBufferSize'] ?? 8 * 1024 * 1024),
            ]],
        ];
        foreach ($this->emulationCalls() as $c) {
            if ($child && in_array($c[0], ['Emulation.setDeviceMetricsOverride', 'Emulation.setTouchEmulationEnabled'], true)) {
                continue;
            }
            $calls[] = $c;
        }
        foreach (array_merge($ctx->initScripts(), $this->pageInitScripts) as $src) {
            $calls[] = ['Page.addScriptToEvaluateOnNewDocument', ['source' => $src]];
        }
        foreach (array_unique(array_merge($ctx->bindingNames(), array_keys($this->bindings))) as $name) {
            $calls[] = ['Runtime.addBinding', ['name' => '__pwlite_b_' . $name]];
            $calls[] = ['Page.addScriptToEvaluateOnNewDocument', ['source' => self::bindingScript($name)]];
        }
        if ($this->needsInterception()) {
            $calls[] = ['Fetch.enable', $this->fetchParams()];
            $this->fetchEnabled = true;
        }
        $clockIndex = -1;
        if ($ctx->clockScript() !== '') {
            $clockIndex = count($calls);
            $calls[] = ['Page.addScriptToEvaluateOnNewDocument', ['source' => $ctx->clockScript()]];
        }
        // child targets: dedicated workers, and out-of-process iframes when site isolation is on
        $calls[] = ['Target.setAutoAttach', ['autoAttach' => true, 'waitForDebuggerOnStart' => true, 'flatten' => true]];
        $calls[] = ['Runtime.runIfWaitingForDebugger'];
        $res = $this->t->callMany($calls, $sid, true);
        if ($clockIndex >= 0) {
            $this->clockScriptIds[$sid] = (string)($res[$clockIndex]['identifier'] ?? '');
        }
        $this->loadFrameTree((array)($res[1]['frameTree'] ?? []), '', $child ? $sid : '');
    }

    /** @internal an out-of-process iframe attached */
    private function attachChildSession(string $sid, array $info): void
    {
        $self = $this;
        $this->childSessions[$sid] = $this->t->on($sid, static function (string $method, array $params) use ($self, $sid): void {
            $self->onProtocolEvent($method, $params, $sid);
        });
        $frame = $this->frames[(string)$info['targetId']] ?? null;
        if ($frame !== null) {
            $frame->sessionId = $sid;
            $frame->resetContexts();
        }
        $this->t->async(static function () use ($self, $sid): void {
            try {
                $self->initializeChild($sid);
            } catch (Exception $e) {
            }
        });
    }

    /** @internal */
    public function initializeChild(string $sid): void
    {
        $this->initializeSession($sid, true);
        $this->poke();
    }

    /** @internal send to the page session and every out-of-process iframe session */
    public function sendAll(string $method, array $params = []): void
    {
        $this->send($method, $params);
        foreach (array_keys($this->childSessions) as $sid) {
            try {
                $this->sendOn((string)$sid, $method, $params);
            } catch (Exception $e) {
            }
        }
    }

    private function emulationCalls(): array
    {
        $o = $this->context->options();
        $calls = [];
        $vp = array_key_exists('viewport', $o) ? $o['viewport'] : ['width' => 1280, 'height' => 720];
        $this->viewport = is_array($vp) ? ['width' => (int)$vp['width'], 'height' => (int)$vp['height']] : null;
        if ($this->viewport !== null) {
            $calls[] = ['Emulation.setDeviceMetricsOverride', $this->metrics($this->viewport)];
        }
        if (!empty($o['hasTouch']) || !empty($o['isMobile'])) {
            $calls[] = ['Emulation.setTouchEmulationEnabled', ['enabled' => !empty($o['hasTouch']), 'maxTouchPoints' => 1]];
        }
        $ua = (string)($o['userAgent'] ?? $this->browser->defaultUserAgent());
        $ua_p = ['userAgent' => $ua];
        if (isset($o['locale'])) {
            $ua_p['acceptLanguage'] = (string)$o['locale'];
        }
        $calls[] = ['Network.setUserAgentOverride', $ua_p];
        if (isset($o['locale'])) {
            $calls[] = ['Emulation.setLocaleOverride', ['locale' => (string)$o['locale']]];
        }
        if (isset($o['timezoneId'])) {
            $calls[] = ['Emulation.setTimezoneOverride', ['timezoneId' => (string)$o['timezoneId']]];
        }
        $geo = $this->context->geolocation();
        if ($geo !== null) {
            $calls[] = ['Emulation.setGeolocationOverride', ['latitude' => (float)$geo['latitude'], 'longitude' => (float)$geo['longitude'], 'accuracy' => (float)($geo['accuracy'] ?? 0)]];
        }
        $this->media = [
            'colorScheme' => $o['colorScheme'] ?? 'light',
            'reducedMotion' => $o['reducedMotion'] ?? null,
            'forcedColors' => $o['forcedColors'] ?? null,
            'media' => null,
        ];
        $calls[] = ['Emulation.setEmulatedMedia', $this->mediaParams()];
        if (array_key_exists('javaScriptEnabled', $o) && $o['javaScriptEnabled'] === false) {
            $calls[] = ['Emulation.setScriptExecutionDisabled', ['value' => true]];
        }
        if (!empty($o['bypassCSP'])) {
            $calls[] = ['Page.setBypassCSP', ['enabled' => true]];
        }
        if (!empty($o['ignoreHTTPSErrors'])) {
            $calls[] = ['Security.setIgnoreCertificateErrors', ['ignore' => true]];
        }
        $headers = $this->context->extraHTTPHeaders();
        if ($headers !== []) {
            $calls[] = ['Network.setExtraHTTPHeaders', ['headers' => (object)$headers]];
        }
        if ($this->context->isOffline()) {
            $calls[] = ['Network.emulateNetworkConditions', ['offline' => true, 'latency' => 0, 'downloadThroughput' => -1, 'uploadThroughput' => -1]];
        }
        return $calls;
    }

    private function metrics(array $vp): array
    {
        $o = $this->context->options();
        $p = [
            'width' => (int)$vp['width'],
            'height' => (int)$vp['height'],
            'deviceScaleFactor' => (float)($o['deviceScaleFactor'] ?? 1),
            'mobile' => !empty($o['isMobile']),
        ];
        if (isset($o['screen'])) {
            $p['screenWidth'] = (int)$o['screen']['width'];
            $p['screenHeight'] = (int)$o['screen']['height'];
        }
        return $p;
    }

    private function mediaParams(): array
    {
        $features = [];
        foreach (['colorScheme' => 'prefers-color-scheme', 'reducedMotion' => 'prefers-reduced-motion', 'forcedColors' => 'forced-colors'] as $k => $name) {
            $v = $this->media[$k] ?? null;
            if ($v !== null) {
                $features[] = ['name' => $name, 'value' => (string)$v];
            }
        }
        return ['media' => (string)($this->media['media'] ?? ''), 'features' => $features];
    }

    private function loadFrameTree(array $tree, string $parent = '', string $session = ''): void
    {
        if (!isset($tree['frame'])) {
            return;
        }
        $f = (array)$tree['frame'];
        $id = (string)$f['id'];
        $parent = (string)($f['parentId'] ?? $parent);
        $frame = $this->frames[$id] ?? new Frame($this, $id, $parent);
        $frame->parentId = $parent;
        $frame->sessionId = $session;
        // events (frameNavigated) may already have arrived with newer data than this snapshot
        if ($frame->url === '') {
            $frame->url = (string)($f['url'] ?? '') . (string)($f['urlFragment'] ?? '');
        }
        if ($frame->name === '') {
            $frame->name = (string)($f['name'] ?? '');
        }
        if ($frame->loaderId === '') {
            $frame->loaderId = (string)($f['loaderId'] ?? '');
        }
        $this->frames[$id] = $frame;
        if ($parent === '' && $session === '') {
            $this->mainFrameId = $id;
        }
        foreach ((array)($tree['childFrames'] ?? []) as $child) {
            $this->loadFrameTree((array)$child, $id, $session);
        }
    }

    // ------------------------------------------------------------ protocol events

    /** @internal */
    public function onProtocolEvent(string $method, array $p, string $session = ''): void
    {
        if ($session === '') {
            $session = $this->sessionId;
        }
        $childSession = $session === $this->sessionId ? '' : $session;
        if ($method === 'Page.frameRequestedNavigation') {
            if (($p['disposition'] ?? 'currentTab') === 'currentTab') {
                $this->pendingNavs[(string)$p['frameId']] = ++$this->navSeq;
            }
        } elseif ($this->pendingNavs !== [] && in_array($method, ['Page.frameNavigated', 'Page.navigatedWithinDocument', 'Page.frameStoppedLoading',
            'Page.frameClearedScheduledNavigation', 'Page.frameDetached'], true)) {
            $fid = (string)($method === 'Page.frameNavigated' ? $p['frame']['id'] : $p['frameId']);
            if (isset($this->pendingNavs[$fid])) {
                unset($this->pendingNavs[$fid]);
                $this->poke();
            }
        }
        switch ($method) {
            case 'Page.frameAttached':
                $id = (string)$p['frameId'];
                if (!isset($this->frames[$id])) {
                    $this->frames[$id] = new Frame($this, $id, (string)($p['parentFrameId'] ?? ''));
                    $this->frames[$id]->sessionId = $childSession;
                    $this->emit('frameattached', $this->frames[$id]);
                }
                break;
            case 'Page.frameNavigated':
                $f = (array)$p['frame'];
                $id = (string)$f['id'];
                $parent = (string)($f['parentId'] ?? '');
                $frame = $this->frames[$id] ?? null;
                if ($frame === null) {
                    $frame = new Frame($this, $id, $parent);
                    $frame->sessionId = $childSession;
                    $this->frames[$id] = $frame;
                }
                if ($parent === '' && $childSession === '') {
                    $this->mainFrameId = $id;
                }
                $frame->url = (string)($f['url'] ?? '') . (string)($f['urlFragment'] ?? '');
                $frame->name = (string)($f['name'] ?? '');
                $frame->loaderId = (string)($f['loaderId'] ?? '');
                // child frames of the old document are gone
                foreach ($this->frames as $cid => $child) {
                    if ($child->parentId === $id) {
                        $this->detachFrame($cid);
                    }
                }
                $this->emit('framenavigated', $frame);
                $this->poke();
                break;
            case 'Page.navigatedWithinDocument':
                $frame = $this->frames[(string)$p['frameId']] ?? null;
                if ($frame !== null) {
                    $frame->url = (string)$p['url'];
                    $frame->sameDocumentNavigations++;
                    $this->emit('framenavigated', $frame);
                    $this->poke();
                }
                break;
            case 'Page.frameDetached':
                if (($p['reason'] ?? '') !== 'swap') {
                    $this->detachFrame((string)$p['frameId']);
                    $this->poke();
                }
                break;
            case 'Page.lifecycleEvent':
                $frame = $this->frames[(string)$p['frameId']] ?? null;
                if ($frame === null) {
                    break;
                }
                $name = (string)$p['name'];
                $loader = (string)$p['loaderId'];
                if ($name === 'init') {
                    $frame->lifecycleLoader = $loader;
                    $frame->lifecycle = [];
                }
                if ($frame->lifecycleLoader === $loader || $frame->lifecycleLoader === '') {
                    $frame->lifecycleLoader = $loader;
                    $frame->lifecycle[$name] = true;
                }
                if ($frame->id === $this->mainFrameId) {
                    if ($name === 'load') {
                        $this->emit('load', $this);
                    } elseif ($name === 'DOMContentLoaded') {
                        $this->emit('domcontentloaded', $this);
                    }
                }
                $this->poke();
                break;
            case 'Runtime.executionContextCreated':
                $c = (array)$p['context'];
                $aux = (array)($c['auxData'] ?? []);
                $fid = (string)($aux['frameId'] ?? '');
                $frame = $this->frames[$fid] ?? null;
                if ($frame === null && $fid !== '') {
                    // can arrive before Page.getFrameTree's result during initialize()
                    $frame = new Frame($this, $fid, '');
                    $frame->sessionId = $childSession;
                    $this->frames[$fid] = $frame;
                }
                if ($frame !== null && $frame->session() === $session) {
                    if (!empty($aux['isDefault'])) {
                        $frame->mainContext = (int)$c['id'];
                    } elseif (($c['name'] ?? '') === Injected::WORLD && $frame->utilContext === 0) {
                        $frame->utilContext = (int)$c['id'];
                    }
                    $this->poke();
                }
                break;
            case 'Runtime.executionContextDestroyed':
                $cid = (int)$p['executionContextId'];
                foreach ($this->frames as $frame) {
                    if ($frame->session() === $session) {
                        $frame->contextDestroyed($cid);
                    }
                }
                break;
            case 'Runtime.executionContextsCleared':
                foreach ($this->frames as $frame) {
                    if ($frame->session() === $session) {
                        $frame->resetContexts();
                    }
                }
                break;
            case 'Runtime.consoleAPICalled':
                $this->onConsole($p, $session);
                break;
            case 'Runtime.exceptionThrown':
                $d = (array)$p['exceptionDetails'];
                $ex = (array)($d['exception'] ?? []);
                $desc = (string)($ex['description'] ?? $d['text'] ?? '');
                $first = (string)preg_replace('/^Uncaught /', '', explode("\n", $desc)[0]);
                $name = (string)($ex['className'] ?? 'Error');
                $msg = $first;
                if (preg_match('/^([A-Za-z_$][\w$]*): (.*)$/s', $first, $mm) === 1) {
                    $name = $mm[1];
                    $msg = $mm[2];
                }
                $err = new JSError($name, $msg, $desc);
                $this->errorLog[] = $err;
                if (count($this->errorLog) > 200) {
                    array_shift($this->errorLog);
                }
                $this->emit('pageerror', $err);
                $this->context->emitFromPage('weberror', $err);
                break;
            case 'Runtime.bindingCalled':
                $this->onBindingCalled($p);
                break;
            case 'Page.javascriptDialogOpening':
                $this->onDialog($p);
                break;
            case 'Page.fileChooserOpened':
                $this->emit('filechooser', new FileChooser($this, (int)($p['backendNodeId'] ?? 0), ($p['mode'] ?? '') === 'selectMultiple', $this->frames[(string)($p['frameId'] ?? '')] ?? null));
                break;
            case 'Network.requestWillBeSent':
                $this->onRequest($p, $session);
                break;
            case 'Network.responseReceived':
                $this->onResponse($p);
                break;
            case 'Network.loadingFinished':
                $req = $this->requests[(string)$p['requestId']] ?? null;
                if ($req !== null) {
                    unset($this->requests[(string)$p['requestId']]);
                    if ($req->response !== null) {
                        $req->response->encodedLength = (int)($p['encodedDataLength'] ?? 0);
                    }
                    $req->finished = true;
                    $req->endTime = microtime(true);
                    $this->recordHar($req);
                    $this->emitBoth('requestfinished', $req);
                    $this->poke();
                }
                break;
            case 'Network.loadingFailed':
                $req = $this->requests[(string)$p['requestId']] ?? null;
                if ($req !== null) {
                    unset($this->requests[(string)$p['requestId']]);
                    $req->failure = (string)($p['errorText'] ?? 'failed');
                    $req->finished = true;
                    $req->endTime = microtime(true);
                    $this->recordHar($req);
                    $this->emitBoth('requestfailed', $req);
                    $this->poke();
                }
                break;
            case 'Fetch.requestPaused':
                $self = $this;
                $this->t->async(static function () use ($self, $p, $session): void {
                    $self->onRequestPaused($p, $session);
                });
                break;
            case 'Fetch.authRequired':
                $self = $this;
                $cred = $this->context->httpCredentials();
                $this->t->async(static function () use ($self, $p, $cred, $session): void {
                    $resp = $cred === null ? ['response' => 'CancelAuth'] : ['response' => 'ProvideCredentials', 'username' => (string)$cred['username'], 'password' => (string)$cred['password']];
                    $self->sendOn($session, 'Fetch.continueWithAuth', ['requestId' => $p['requestId'], 'authChallengeResponse' => $resp]);
                });
                break;
            case 'Target.attachedToTarget':
                $info = (array)$p['targetInfo'];
                $sid = (string)$p['sessionId'];
                $self = $this;
                $t = $this->t;
                if (($info['type'] ?? '') === 'iframe') {
                    $this->attachChildSession($sid, $info);
                } elseif (($info['type'] ?? '') === 'worker') {
                    $w = new Worker($this->t, $sid, (string)($info['url'] ?? ''), $this->timeoutSeconds([]));
                    $this->workers[$sid] = $w;
                    $this->t->async(static function () use ($self, $w): void {
                        $w->initialize();
                        $self->emit('worker', $w);
                    });
                } else {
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
                $w = $this->workers[$sid] ?? null;
                if ($w !== null) {
                    unset($this->workers[$sid]);
                    $w->didClose();
                }
                if (isset($this->childSessions[$sid])) {
                    $this->t->off($sid, $this->childSessions[$sid]);
                    unset($this->childSessions[$sid]);
                    foreach ($this->frames as $f) {
                        if ($f->sessionId === $sid) {
                            $f->sessionId = '';
                            $f->resetContexts();
                        }
                    }
                }
                break;
            case 'Network.webSocketCreated':
                $ws = new WebSocket($this, (string)$p['url']);
                $this->sockets[(string)$p['requestId']] = $ws;
                $this->emit('websocket', $ws);
                break;
            case 'Network.webSocketFrameSent':
            case 'Network.webSocketFrameReceived':
                $ws = $this->sockets[(string)$p['requestId']] ?? null;
                $ws?->onFrame($method === 'Network.webSocketFrameSent' ? 'framesent' : 'framereceived', (array)($p['response'] ?? []));
                break;
            case 'Network.webSocketFrameError':
                ($this->sockets[(string)$p['requestId']] ?? null)?->onError((string)($p['errorMessage'] ?? ''));
                break;
            case 'Network.webSocketClosed':
                $ws = $this->sockets[(string)$p['requestId']] ?? null;
                if ($ws !== null) {
                    unset($this->sockets[(string)$p['requestId']]);
                    $ws->onClose();
                }
                break;
            case 'Page.screencastFrame':
                $data = (string)base64_decode((string)$p['data']);
                $ts = (float)($p['metadata']['timestamp'] ?? microtime(true));
                foreach ($this->screencastConsumers as $fn) {
                    $fn($data, $ts);
                }
                $self = $this;
                $ack = (int)$p['sessionId'];
                $this->t->async(static function () use ($self, $ack): void {
                    try {
                        $self->send('Page.screencastFrameAck', ['sessionId' => $ack]);
                    } catch (Exception $e) {
                    }
                });
                break;
            case 'Inspector.targetCrashed':
                $this->emit('crash', $this);
                break;
        }
    }

    private function detachFrame(string $id): void
    {
        $f = $this->frames[$id] ?? null;
        if ($f === null) {
            return;
        }
        foreach ($this->frames as $cid => $child) {
            if ($child->parentId === $id) {
                $this->detachFrame($cid);
            }
        }
        $f->detached = true;
        unset($this->frames[$id]);
        $this->emit('framedetached', $f);
    }

    private function emitBoth(string $event, mixed $arg): void
    {
        $this->emit($event, $arg);
        $this->context->emitFromPage($event, $arg);
    }

    private function onConsole(array $p, string $session): void
    {
        $cid = (int)($p['executionContextId'] ?? 0);
        $owner = null;
        foreach ($this->frames as $f) {
            if ($f->session() !== $session || $cid === 0) {
                continue;
            }
            if ($f->utilContext === $cid) {
                return;
            }
            if ($f->mainContext === $cid) {
                $owner = $f;
            }
        }
        $owner ??= $this->mainFrame();
        $texts = [];
        $values = [];
        foreach ((array)($p['args'] ?? []) as $a) {
            $a = (array)$a;
            if (array_key_exists('value', $a)) {
                $v = $a['value'];
                $values[] = $v;
                $texts[] = is_bool($v) ? ($v ? 'true' : 'false') : (is_null($v) ? 'null' : (is_scalar($v) ? (string)$v : (string)json_encode($v)));
            } elseif (isset($a['unserializableValue'])) {
                $values[] = Util::remoteValue($a);
                $texts[] = (string)$a['unserializableValue'];
            } else {
                $d = (string)($a['description'] ?? $a['type'] ?? '');
                $values[] = $d;
                $texts[] = ($a['type'] ?? '') === 'undefined' ? 'undefined' : $d;
            }
        }
        $frame0 = (array)($p['stackTrace']['callFrames'][0] ?? []);
        $loc = ['url' => (string)($frame0['url'] ?? ''), 'lineNumber' => (int)($frame0['lineNumber'] ?? 0), 'columnNumber' => (int)($frame0['columnNumber'] ?? 0)];
        $type = (string)$p['type'];
        $msg = new ConsoleMessage($this, $type === 'warning' ? 'warning' : $type, implode(' ', $texts), $values, $loc, $owner, array_map(static fn($a): array => (array)$a, (array)($p['args'] ?? [])));
        $this->context->activeTracing()?->onConsole($this, $msg);
        $this->consoleLog[] = $msg;
        if (count($this->consoleLog) > 200) {
            array_shift($this->consoleLog);
        }
        $this->emitBoth('console', $msg);
    }

    private function onDialog(array $p): void
    {
        $d = new Dialog($this, (string)$p['type'], (string)$p['message'], (string)($p['defaultPrompt'] ?? ''));
        if ($this->listenerCount('dialog') > 0 || $this->context->hasListeners('dialog')) {
            $this->emitBoth('dialog', $d);
            return;
        }
        // Playwright default: auto-dismiss (beforeunload is accepted)
        $this->t->async(static function () use ($d): void {
            try {
                $d->type() === 'beforeunload' ? $d->accept() : $d->dismiss();
            } catch (Exception $e) {
            }
        });
    }

    private function onRequest(array $p, string $session = ''): void
    {
        $id = (string)$p['requestId'];
        $r = (array)$p['request'];
        $redirectedFrom = null;
        if (isset($p['redirectResponse'])) {
            $prev = $this->requests[$id] ?? null;
            if ($prev !== null) {
                $prev->response = $this->makeResponse($prev, (array)$p['redirectResponse']);
                $prev->finished = true;
                $prev->endTime = microtime(true);
                $this->recordHar($prev);
                $this->emitBoth('response', $prev->response);
                $this->emitBoth('requestfinished', $prev);
                $redirectedFrom = $prev;
            }
        }
        $type = strtolower((string)($p['type'] ?? 'other'));
        $loader = (string)($p['loaderId'] ?? '');
        $isNav = $id === $loader && $type === 'document';
        $req = new Request(
            $this,
            $id,
            (string)$r['url'] . (string)($r['urlFragment'] ?? ''),
            (string)$r['method'],
            (array)($r['headers'] ?? []),
            isset($r['postData']) ? (string)$r['postData'] : null,
            $type,
            (string)($p['frameId'] ?? ''),
            $isNav,
            $redirectedFrom,
        );
        $req->session = $session;
        $this->requests[$id] = $req;
        if ($isNav) {
            $this->navRequests[$loader] = $req;
            if (count($this->navRequests) > 8) {
                array_shift($this->navRequests);
            }
        }
        $this->requestLog[] = $req;
        if (count($this->requestLog) > 100) {
            array_shift($this->requestLog);
        }
        $this->emitBoth('request', $req);
    }

    private function makeResponse(Request $req, array $r): Response
    {
        return new Response(
            $this,
            $req,
            (string)$r['url'],
            (int)$r['status'],
            (string)($r['statusText'] ?? ''),
            (array)($r['headers'] ?? []),
            (string)($r['remoteIPAddress'] ?? ''),
            (int)($r['remotePort'] ?? 0),
            (array)($r['securityDetails'] ?? []),
            (bool)($r['fromServiceWorker'] ?? false),
        );
    }

    private function onResponse(array $p): void
    {
        $req = $this->requests[(string)$p['requestId']] ?? null;
        if ($req === null) {
            return;
        }
        $req->response = $this->makeResponse($req, (array)$p['response']);
        $this->emitBoth('response', $req->response);
        $this->poke();
    }

    /** @internal */
    public function navigationResponse(string $loaderId): ?Response
    {
        $req = $this->navRequests[$loaderId] ?? null;
        while ($req !== null && $req->redirectedTo !== null) {
            $req = $req->redirectedTo;
        }
        return $req?->response;
    }

    // ------------------------------------------------------------ routing

    private function needsInterception(): bool
    {
        return $this->routes !== [] || $this->context->hasRoutes() || $this->context->httpCredentials() !== null;
    }

    private function fetchParams(): array
    {
        return ['patterns' => [['urlPattern' => '*', 'requestStage' => 'Request']], 'handleAuthRequests' => $this->context->httpCredentials() !== null];
    }

    /** @internal */
    public function syncInterception(): void
    {
        $need = $this->needsInterception();
        if ($need === $this->fetchEnabled || $this->closed) {
            return;
        }
        $this->fetchEnabled = $need;
        $this->sendAll($need ? 'Fetch.enable' : 'Fetch.disable', $need ? $this->fetchParams() : []);
    }

    /** @internal */
    public function onRequestPaused(array $p, string $session = ''): void
    {
        $nid = (string)($p['networkId'] ?? $p['requestId']);
        $req = $this->requests[$nid] ?? null;
        if ($req === null) {
            $r = (array)$p['request'];
            $req = new Request($this, $nid, (string)$r['url'] . (string)($r['urlFragment'] ?? ''), (string)$r['method'], (array)($r['headers'] ?? []),
                isset($r['postData']) ? (string)$r['postData'] : null, strtolower((string)($p['resourceType'] ?? 'other')), (string)($p['frameId'] ?? ''), false);
        }
        $route = new Route($this, (string)$p['requestId'], $req, $session);
        $base = $this->context->baseURL();
        $handlers = array_merge(array_reverse($this->routes), array_reverse($this->context->routeHandlers()));
        try {
            foreach ($handlers as $h) {
                if (!$h->matches($req->url(), $base)) {
                    continue;
                }
                if ($h->expired()) {
                    continue;
                }
                $h->count++;
                ($h->handler)($route, $req);
                if ($route->isHandled()) {
                    return;
                }
                if ($route->fellBack) {
                    $route->fellBack = false;
                    continue;
                }
                break;
            }
            if (!$route->isHandled()) {
                $route->continue();
            }
        } catch (\Throwable $e) {
            if (!$route->isHandled()) {
                try {
                    $route->continue();
                } catch (\Throwable $e2) {
                }
            }
            if (!($e instanceof Exception) || !str_contains($e->getMessage(), 'closed')) {
                trigger_error('native_playwright route handler error: ' . $e->getMessage(), E_USER_WARNING);
            }
        }
    }

    /**
     * $url: glob ("**\/api/*"), "/regex/i", or Closure(string $url): bool
     * $handler: function(Route $route, Request $request)
     * options: times
     */
    public function route(string|\Closure $url, \Closure $handler, array $options = []): void
    {
        $this->routes[] = new RouteHandler($url, $handler, (int)($options['times'] ?? 0));
        $this->syncInterception();
    }

    public function unroute(string|\Closure $url, ?\Closure $handler = null): void
    {
        $this->routes = array_values(array_filter($this->routes, static fn(RouteHandler $h): bool => !($h->url === $url && ($handler === null || $h->handler === $handler))));
        $this->syncInterception();
    }

    public function unrouteAll(): void
    {
        $this->routes = [];
        $this->syncInterception();
    }

    // ------------------------------------------------------------ bindings / init scripts

    /** @internal */
    public static function bindingScript(string $name): string
    {
        $n = Locator::js($name);
        return '(() => { const n = ' . $n . '; const b = globalThis["__pwlite_b_" + n]; if (!b || globalThis[n]) return; '
            . 'const cbs = new Map(); let seq = 0; const d = globalThis.__pwliteDeliver || (globalThis.__pwliteDeliver = {}); '
            . 'd[n] = (id, ok, v) => { const c = cbs.get(id); if (!c) return; cbs.delete(id); ok ? c[0](v) : c[1](new Error(v)); }; '
            . 'Object.defineProperty(globalThis, n, { configurable: true, value: (...args) => new Promise((res, rej) => { const id = ++seq; cbs.set(id, [res, rej]); b(JSON.stringify({ id, args })); }) }); })()';
    }

    /** $fn(array $source, ...$args) where $source = ['page' => Page, 'frame' => Frame, 'context' => BrowserContext] */
    public function exposeBinding(string $name, \Closure $fn): void
    {
        $this->bindings[$name] = $fn;
        $this->installBinding($name);
    }

    public function exposeFunction(string $name, \Closure $fn): void
    {
        $this->exposeBinding($name, static fn(array $source, mixed ...$args): mixed => $fn(...$args));
    }

    /** @internal */
    public function installBinding(string $name): void
    {
        $src = self::bindingScript($name);
        $this->sendAll('Runtime.addBinding', ['name' => '__pwlite_b_' . $name]);
        $this->sendAll('Page.addScriptToEvaluateOnNewDocument', ['source' => $src]);
        foreach ($this->frames as $f) {
            try {
                $f->evaluate($src);
            } catch (Exception $e) {
            }
        }
    }

    private function onBindingCalled(array $p): void
    {
        $name = (string)$p['name'];
        if (!str_starts_with($name, '__pwlite_b_')) {
            return;
        }
        $name = substr($name, 11);
        $fn = $this->bindings[$name] ?? $this->context->binding($name);
        if ($fn === null) {
            return;
        }
        $payload = json_decode((string)$p['payload'], true);
        $cid = (int)$p['executionContextId'];
        $frame = null;
        foreach ($this->frames as $f) {
            if ($f->mainContext === $cid) {
                $frame = $f;
            }
        }
        $self = $this;
        $source = ['page' => $this, 'frame' => $frame ?? $this->mainFrame(), 'context' => $this->context];
        $this->t->async(static function () use ($self, $fn, $payload, $cid, $name, $source): void {
            $ok = true;
            try {
                $result = $fn($source, ...(array)($payload['args'] ?? []));
            } catch (\Throwable $e) {
                $ok = false;
                $result = $e->getMessage();
            }
            $expr = 'globalThis.__pwliteDeliver[' . Locator::js($name) . '](' . (int)($payload['id'] ?? 0) . ', ' . ($ok ? 'true' : 'false') . ', ' . Locator::js($result) . ')';
            try {
                $self->send('Runtime.evaluate', ['expression' => $expr, 'contextId' => $cid]);
            } catch (Exception $e) {
            }
        });
    }

    /** $script: JS source, or ['path' => file] / ['content' => js] */
    /** @internal run $fn as a trace action when the context is tracing */
    public function traced(string $class, string $method, array $params, string $title, \Closure $fn): mixed
    {
        $tr = $this->context->activeTracing();
        return $tr === null ? $fn() : $tr->action($this, $class, $method, $params, $title, $fn);
    }

    /** @internal true while the page has out-of-process iframes (their input is routed by an async hit test) */
    public function hasOutOfProcessFrames(): bool
    {
        return $this->childSessions !== [];
    }

    /** @internal requests that have a response but whose body is still loading */
    public function inflightResponses(): int
    {
        $n = 0;
        foreach ($this->requests as $r) {
            if ($r->response !== null) {
                $n++;
            }
        }
        return $n;
    }

    /** @internal on context close: put still-loading responses into the HAR as they are */
    public function recordInflightHar(): void
    {
        foreach ($this->requests as $id => $r) {
            if ($r->response !== null) {
                unset($this->requests[$id]);
                $this->recordHar($r);
            }
        }
    }

    private function recordHar(Request $req): void
    {
        $self = $this;
        $tr = $this->context->activeTracing();
        if ($tr !== null) {
            $tr->pending++;
            $this->t->async(static function () use ($tr, $self, $req): void {
                try {
                    $tr->onRequestFinished($self, $req);
                } finally {
                    $tr->pending--;
                }
            });
        }
        $hars = $this->context->harRecorders();
        if ($hars === []) {
            return;
        }
        foreach ($hars as $h) {
            $h->pending++;
            // fetching the body is a CDP call: never block the event path (Swoole reader coroutine)
            $this->t->async(static function () use ($h, $self, $req): void {
                try {
                    $h->record($self, $req);
                } finally {
                    $h->pending--;
                }
            });
        }
    }

    /** Serve this page's requests from a HAR file; see BrowserContext::routeFromHAR() for options. */
    public function routeFromHAR(string $har, array $options = []): void
    {
        if (!empty($options['update'])) {
            $this->context->addHarRecorder(new Har(['path' => $har, 'content' => $options['updateContent'] ?? null, 'mode' => $options['updateMode'] ?? 'minimal',
                'urlFilter' => $options['url'] ?? null, '_page' => spl_object_id($this)], $this->context->baseURL()));
            return;
        }
        $this->route($options['url'] ?? '**/*', Har::router($har, $options));
    }

    /** @internal */
    public function transportForEvents(): Transport
    {
        return $this->t;
    }

    /**
     * Intercept WebSockets the page opens to $url (glob, "/regex/" or Closure(string $url): bool).
     * Must be set up before the page creates the socket. See WebSocketRoute.
     */
    public function routeWebSocket(string|\Closure $url, \Closure $handler): void
    {
        $this->wsRoutes[] = [$url, $handler];
        $this->context->ensureWebSocketBridge();
    }

    /** @internal */
    public function webSocketHandler(string $url): ?\Closure
    {
        foreach (array_reverse($this->wsRoutes) as [$pattern, $handler]) {
            if (Util::urlMatches($pattern, $url, $this->context->baseURL())) {
                return $handler;
            }
        }
        return null;
    }

    /** @internal messages from the WebSocket mock in the page */
    public function onWebSocketBridge(Frame $frame, array $m): void
    {
        $key = $frame->id . ':' . (int)$m['id'];
        if (($m['type'] ?? '') === 'create') {
            $url = (string)$m['url'];
            $route = new WebSocketRoute($frame, (int)$m['id'], $url);
            $handler = $this->webSocketHandler($url) ?? $this->context->webSocketHandler($url);
            if ($handler === null) {
                $route->command(['type' => 'passthrough']);
                return;
            }
            $this->wsRouted[$key] = $route;
            $handler($route);
            $route->command($route->routedCommand());
            return;
        }
        $route = $this->wsRouted[$key] ?? null;
        $route?->dispatch($m);
    }

    /** @var array<int, \Closure> screencast frame consumers (video, tracing) */
    private array $screencastConsumers = [];
    private int $screencastSeq = 0;
    private bool $screencasting = false;
    private ?Video $video = null;

    /** @internal frames as (jpeg bytes, timestamp seconds); opts: maxWidth, maxHeight, quality */
    public function addScreencastConsumer(\Closure $fn, array $opts = []): int
    {
        $id = ++$this->screencastSeq;
        $this->screencastConsumers[$id] = $fn;
        if (!$this->screencasting && !$this->closed) {
            $this->screencasting = true;
            $vp = $this->viewport ?? ['width' => 800, 'height' => 600];
            $this->send('Page.startScreencast', [
                'format' => 'jpeg', 'quality' => (int)($opts['quality'] ?? 90), 'everyNthFrame' => 1,
                'maxWidth' => (int)($opts['maxWidth'] ?? $vp['width']), 'maxHeight' => (int)($opts['maxHeight'] ?? $vp['height']),
            ]);
        }
        return $id;
    }

    /** @internal */
    public function removeScreencastConsumer(int $id): void
    {
        unset($this->screencastConsumers[$id]);
        if ($this->screencastConsumers === [] && $this->screencasting) {
            $this->screencasting = false;
            if (!$this->closed) {
                try {
                    $this->send('Page.stopScreencast');
                } catch (Exception $e) {
                }
            }
        }
    }

    /** Video of this page when the context records video (recordVideo option), otherwise null. */
    public function video(): ?Video
    {
        return $this->video;
    }

    /** @internal */
    public function startVideo(array $opts): void
    {
        $size = isset($opts['size']) ? (array)$opts['size'] : null;
        if ($size === null) {
            $vp = $this->viewport ?? ['width' => 800, 'height' => 600];
            $scale = min(1.0, 800 / max($vp['width'], $vp['height']));
            $size = ['width' => (int)floor($vp['width'] * $scale), 'height' => (int)floor($vp['height'] * $scale)];
        }
        $path = rtrim((string)$opts['dir'], '/') . '/' . bin2hex(random_bytes(16)) . '.webm';
        $this->video = new Video($this, $path, (int)$size['width'], (int)$size['height']);
    }

    private ?Coverage $coverage = null;
    private ?Accessibility $accessibility = null;

    /** JS/CSS coverage (Chromium). */
    public function coverage(): Coverage
    {
        return $this->coverage ??= new Coverage($this);
    }

    /** Accessibility tree snapshots. */
    public function accessibility(): Accessibility
    {
        return $this->accessibility ??= new Accessibility($this);
    }

    /** Fake time (shared with the context): see Clock. */
    public function clock(): Clock
    {
        return $this->context->clock();
    }

    /** @internal */
    public function setClockScript(string $src): void
    {
        foreach (array_merge([$this->sessionId], array_keys($this->childSessions)) as $sid) {
            $sid = (string)$sid;
            try {
                if (($this->clockScriptIds[$sid] ?? '') !== '') {
                    $this->sendOn($sid, 'Page.removeScriptToEvaluateOnNewDocument', ['identifier' => $this->clockScriptIds[$sid]]);
                }
                $r = $this->sendOn($sid, 'Page.addScriptToEvaluateOnNewDocument', ['source' => $src]);
                $this->clockScriptIds[$sid] = (string)($r['identifier'] ?? '');
            } catch (Exception $e) {
            }
        }
    }

    /** Up to 200 most recent console messages. */
    public function consoleMessages(): array
    {
        return $this->consoleLog;
    }

    /** Up to 200 most recent uncaught page errors. */
    public function pageErrors(): array
    {
        return $this->errorLog;
    }

    /** Up to 100 most recent network requests. */
    public function requests(): array
    {
        return $this->requestLog;
    }

    /** @return list<Worker> dedicated web workers of this page */
    public function workers(): array
    {
        return array_values($this->workers);
    }

    /** Playwright Inspector is not available: no-op. */
    /** No-op: there is no Playwright Inspector without Node; kept for API parity. */
    public function pause(): void
    {
    }

    /**
     * Run $handler whenever $locator (an overlay, cookie banner, ...) is visible before an action.
     * options: noWaitAfter (bool, default false: wait until the overlay is hidden), times (int, 0 = unlimited)
     */
    public function addLocatorHandler(Locator $locator, \Closure $handler, array $options = []): void
    {
        $this->locatorHandlers[] = [$locator, $handler, (bool)($options['noWaitAfter'] ?? false), (int)($options['times'] ?? 0), 0];
    }

    public function removeLocatorHandler(Locator $locator): void
    {
        $this->locatorHandlers = array_values(array_filter(
            $this->locatorHandlers,
            static fn(array $h): bool => $h[0]->selector() !== $locator->selector()
        ));
    }

    /** @internal called before each action attempt */
    public function runLocatorHandlers(): void
    {
        if ($this->locatorHandlers === [] || $this->runningLocatorHandler) {
            return;
        }
        $this->runningLocatorHandler = true;
        try {
            foreach ($this->locatorHandlers as $i => $h) {
                [$loc, $fn, $noWaitAfter, $times] = $h;
                if (!$loc->isVisible()) {
                    continue;
                }
                $fn($loc);
                $this->locatorHandlers[$i][4]++;
                if (!$noWaitAfter) {
                    $loc->waitFor(['state' => 'hidden']);
                }
                if ($times > 0 && $this->locatorHandlers[$i][4] >= $times) {
                    unset($this->locatorHandlers[$i]);
                }
            }
            $this->locatorHandlers = array_values($this->locatorHandlers);
        } finally {
            $this->runningLocatorHandler = false;
        }
    }

    public function addInitScript(string|array $script, mixed $arg = null): void
    {
        $src = BrowserContext::scriptSource($script, $arg);
        $this->pageInitScripts[] = $src;
        $this->sendAll('Page.addScriptToEvaluateOnNewDocument', ['source' => $src]);
    }

    // ------------------------------------------------------------ lifecycle

    /** @internal */
    public function didClose(): void
    {
        if ($this->closed) {
            return;
        }
        $this->closed = true;
        $this->screencasting = false;
        $this->video?->finish();
        $this->t->off($this->sessionId, $this->listenerId);
        foreach ($this->frames as $f) {
            $f->detached = true;
        }
        foreach ($this->workers as $w) {
            $w->didClose();
        }
        $this->workers = [];
        $this->requests = [];
        $this->navRequests = [];
        $this->routes = [];
        $this->bindings = [];
        $this->poke();
        $this->emit('close', $this);
        $this->context->pageClosed($this);
        $this->removeAllListeners();
    }

    public function isClosed(): bool
    {
        return $this->closed;
    }

    /** options: runBeforeUnload */
    public function close(array $options = []): void
    {
        if ($this->closed) {
            return;
        }
        try {
            if (!empty($options['runBeforeUnload'])) {
                $this->send('Page.close');
                return;
            }
            $this->browser->send('Target.closeTarget', ['targetId' => $this->targetId]);
            $self = $this;
            $this->waitForCondition(static fn(): bool => $self->isClosed(), 5.0, 'page.close');
        } catch (Exception $e) {
            $this->didClose();
        }
        if ($this->context->ownedBy($this)) {
            $this->context->close();
        }
    }

    /** @internal */
    public function setOpener(?Page $opener): void
    {
        $this->opener = $opener;
    }

    public function opener(): ?Page
    {
        return $this->opener;
    }

    public function context(): BrowserContext
    {
        return $this->context;
    }

    /** @internal */
    public function emitDownload(Download $d, string $frameId = ''): void
    {
        if (isset($this->pendingNavs[$frameId])) {
            unset($this->pendingNavs[$frameId]);
            $this->poke(); // wake an action waiting for this navigation
        }
        $this->emit('download', $d);
    }

    /** @internal */
    public function emitPopup(Page $p): void
    {
        $this->emit('popup', $p);
    }

    protected function onListenerAdded(string $event): void
    {
        if ($event === 'filechooser' && !$this->fileChooserIntercepted) {
            $this->fileChooserIntercepted = true;
            $self = $this;
            $this->t->async(static function () use ($self): void {
                $self->send('Page.setInterceptFileChooserDialog', ['enabled' => true]);
            });
        }
    }

    // ------------------------------------------------------------ frames

    public function mainFrame(): Frame
    {
        $f = $this->frames[$this->mainFrameId] ?? null;
        if ($f === null) {
            throw new Exception('Page has no main frame (closed?)');
        }
        return $f;
    }

    /** @return list<Frame> */
    public function frames(): array
    {
        return array_values($this->frames);
    }

    /** @internal */
    public function frameById(string $id): ?Frame
    {
        return $this->frames[$id] ?? null;
    }

    /** $selector: frame name, or ['name' => ..., 'url' => glob|regex|Closure] */
    public function frame(string|array $selector): ?Frame
    {
        $name = is_string($selector) ? $selector : ($selector['name'] ?? null);
        $url = is_array($selector) ? ($selector['url'] ?? null) : null;
        foreach ($this->frames as $f) {
            if ($name !== null && $f->name !== $name) {
                continue;
            }
            if ($url !== null && !Util::urlMatches($url, $f->url)) {
                continue;
            }
            return $f;
        }
        return null;
    }

    // ------------------------------------------------------------ navigation

    public function url(): string
    {
        return $this->mainFrame()->url;
    }

    public function goto(string $url, array $options = []): ?Response
    {
        return $this->mainFrame()->goto($url, $options);
    }

    private function historyNavigate(\Closure $trigger, array $options): ?Response
    {
        $main = $this->mainFrame();
        $old = $main->loaderId;
        $oldSame = $main->sameDocumentNavigations;
        $event = match ((string)($options['waitUntil'] ?? 'load')) {
            'domcontentloaded' => 'DOMContentLoaded',
            'networkidle' => 'networkIdle',
            'commit' => 'commit',
            default => 'load',
        };
        if (!$trigger()) {
            return null;
        }
        $this->waitForCondition(
            static fn(): bool => ($main->loaderId !== $old && $main->lifecycleReached($main->loaderId, $event)) || $main->sameDocumentNavigations !== $oldSame,
            $this->navigationTimeoutSeconds($options),
            'page.navigation'
        );
        return $main->loaderId !== $old ? $this->navigationResponse($main->loaderId) : null;
    }

    public function reload(array $options = []): ?Response
    {
        $self = $this;
        return $this->traced('Frame', 'reload', [], 'page.reload', fn() => $this->historyNavigate(static function () use ($self): bool {
            $self->send('Page.reload');
            return true;
        }, $options));
    }

    private function goHistory(int $delta, array $options): ?Response
    {
        $self = $this;
        return $this->historyNavigate(static function () use ($self, $delta): bool {
            $h = $self->send('Page.getNavigationHistory');
            $i = (int)$h['currentIndex'] + $delta;
            $entries = (array)$h['entries'];
            if ($i < 0 || $i >= count($entries)) {
                return false;
            }
            $self->send('Page.navigateToHistoryEntry', ['entryId' => $entries[$i]['id']]);
            return true;
        }, $options);
    }

    public function goBack(array $options = []): ?Response
    {
        return $this->traced('Page', 'goBack', [], 'page.goBack', fn() => $this->goHistory(-1, $options));
    }

    public function goForward(array $options = []): ?Response
    {
        return $this->traced('Page', 'goForward', [], 'page.goForward', fn() => $this->goHistory(1, $options));
    }

    public function waitForLoadState(string $state = 'load', array $options = []): void
    {
        $this->mainFrame()->waitForLoadState($state, $options);
    }

    public function waitForURL(string|\Closure $url, array $options = []): void
    {
        $this->mainFrame()->waitForURL($url, $options);
    }

    public function expectNavigation(\Closure $action, array $options = []): ?Response
    {
        return $this->mainFrame()->expectNavigation($action, $options);
    }

    public function waitForTimeout(float $ms): void
    {
        $this->t->sleep($ms / 1000);
    }

    /** Wait for a request matching glob/regex/Closure(Request). options: timeout */
    public function expectRequest(string|\Closure $urlOrPredicate, \Closure $action, array $options = []): Request
    {
        $base = $this->context->baseURL();
        $pred = $urlOrPredicate instanceof \Closure
            ? $urlOrPredicate
            : static fn(Request $r): bool => Util::urlMatches($urlOrPredicate, $r->url(), $base);
        return $this->expectEvent('request', $action, $pred, isset($options['timeout']) ? (float)$options['timeout'] : null);
    }

    public function expectResponse(string|\Closure $urlOrPredicate, \Closure $action, array $options = []): Response
    {
        $base = $this->context->baseURL();
        $pred = $urlOrPredicate instanceof \Closure
            ? $urlOrPredicate
            : static fn(Response $r): bool => Util::urlMatches($urlOrPredicate, $r->url(), $base);
        return $this->expectEvent('response', $action, $pred, isset($options['timeout']) ? (float)$options['timeout'] : null);
    }

    public function waitForRequest(string|\Closure $urlOrPredicate, array $options = []): Request
    {
        return $this->expectRequest($urlOrPredicate, static function (): void {
        }, $options);
    }

    public function waitForResponse(string|\Closure $urlOrPredicate, array $options = []): Response
    {
        return $this->expectResponse($urlOrPredicate, static function (): void {
        }, $options);
    }

    public function expectPopup(\Closure $action, array $options = []): Page
    {
        return $this->expectEvent('popup', $action, $options['predicate'] ?? null, isset($options['timeout']) ? (float)$options['timeout'] : null);
    }

    public function expectDownload(\Closure $action, array $options = []): Download
    {
        return $this->expectEvent('download', $action, $options['predicate'] ?? null, isset($options['timeout']) ? (float)$options['timeout'] : null);
    }

    public function expectConsoleMessage(\Closure $action, array $options = []): ConsoleMessage
    {
        return $this->expectEvent('console', $action, $options['predicate'] ?? null, isset($options['timeout']) ? (float)$options['timeout'] : null);
    }

    public function expectFileChooser(\Closure $action, array $options = []): FileChooser
    {
        return $this->expectEvent('filechooser', $action, $options['predicate'] ?? null, isset($options['timeout']) ? (float)$options['timeout'] : null);
    }

    public function expectDialog(\Closure $action, array $options = []): Dialog
    {
        return $this->expectEvent('dialog', $action, $options['predicate'] ?? null, isset($options['timeout']) ? (float)$options['timeout'] : null);
    }

    // ------------------------------------------------------------ content & evaluation (main frame)

    public function title(): string
    {
        return $this->mainFrame()->title();
    }

    public function content(): string
    {
        return $this->mainFrame()->content();
    }

    public function setContent(string $html, array $options = []): void
    {
        $this->traced('Frame', 'setContent', [], 'page.setContent', fn() => $this->mainFrame()->setContent($html, $options));
    }

    public function evaluate(string $js, mixed $arg = null): mixed
    {
        return $this->traced('Frame', 'evaluateExpression', ['expression' => $js], 'page.evaluate', fn() => $this->mainFrame()->evaluate($js, $arg));
    }

    public function waitForFunction(string $js, mixed $arg = null, array $options = []): mixed
    {
        return $this->mainFrame()->waitForFunction($js, $arg, $options);
    }

    /** Like evaluate(), but returns a handle to the result instead of a copy. */
    public function evaluateHandle(string $js, mixed $arg = null): JSHandle
    {
        return $this->mainFrame()->evaluateHandle($js, $arg);
    }

    /** First element matching $selector (no waiting), or null. Playwright's page.$() */
    public function querySelector(string $selector): ?ElementHandle
    {
        return $this->mainFrame()->querySelector($selector);
    }

    /** @return list<ElementHandle> Playwright's page.$$() */
    public function querySelectorAll(string $selector): array
    {
        return $this->mainFrame()->querySelectorAll($selector);
    }

    public function addScriptTag(array $options): void
    {
        $this->mainFrame()->addScriptTag($options);
    }

    public function addStyleTag(array $options): void
    {
        $this->mainFrame()->addStyleTag($options);
    }

    // ------------------------------------------------------------ locators & selector shortcuts

    public function locator(string $selector, array $options = []): Locator
    {
        return $this->mainFrame()->locator($selector, $options);
    }

    public function getByText(string $text, array $options = []): Locator
    {
        return $this->mainFrame()->getByText($text, $options);
    }

    public function getByRole(string $role, array $options = []): Locator
    {
        return $this->mainFrame()->getByRole($role, $options);
    }

    public function getByLabel(string $text, array $options = []): Locator
    {
        return $this->mainFrame()->getByLabel($text, $options);
    }

    public function getByPlaceholder(string $text, array $options = []): Locator
    {
        return $this->mainFrame()->getByPlaceholder($text, $options);
    }

    public function getByAltText(string $text, array $options = []): Locator
    {
        return $this->mainFrame()->getByAltText($text, $options);
    }

    public function getByTitle(string $text, array $options = []): Locator
    {
        return $this->mainFrame()->getByTitle($text, $options);
    }

    public function getByTestId(string $testId): Locator
    {
        return $this->mainFrame()->getByTestId($testId);
    }

    public function frameLocator(string $selector): FrameLocator
    {
        return $this->mainFrame()->frameLocator($selector);
    }

    public function click(string $selector, array $options = []): void
    {
        $this->mainFrame()->click($selector, $options);
    }

    public function dblclick(string $selector, array $options = []): void
    {
        $this->mainFrame()->dblclick($selector, $options);
    }

    public function tap(string $selector, array $options = []): void
    {
        $this->mainFrame()->tap($selector, $options);
    }

    public function fill(string $selector, string $value, array $options = []): void
    {
        $this->mainFrame()->fill($selector, $value, $options);
    }

    public function type(string $selector, string $text, array $options = []): void
    {
        $this->mainFrame()->type($selector, $text, $options);
    }

    public function press(string $selector, string $key, array $options = []): void
    {
        $this->mainFrame()->press($selector, $key, $options);
    }

    public function hover(string $selector, array $options = []): void
    {
        $this->mainFrame()->hover($selector, $options);
    }

    public function focus(string $selector, array $options = []): void
    {
        $this->mainFrame()->focus($selector, $options);
    }

    public function check(string $selector, array $options = []): void
    {
        $this->mainFrame()->check($selector, $options);
    }

    public function uncheck(string $selector, array $options = []): void
    {
        $this->mainFrame()->uncheck($selector, $options);
    }

    public function setChecked(string $selector, bool $checked, array $options = []): void
    {
        $this->mainFrame()->setChecked($selector, $checked, $options);
    }

    public function selectOption(string $selector, string|array $values, array $options = []): array
    {
        return $this->mainFrame()->selectOption($selector, $values, $options);
    }

    public function setInputFiles(string $selector, string|array $files, array $options = []): void
    {
        $this->mainFrame()->setInputFiles($selector, $files, $options);
    }

    public function dragAndDrop(string $source, string $target, array $options = []): void
    {
        $this->mainFrame()->dragAndDrop($source, $target, $options);
    }

    public function dispatchEvent(string $selector, string $type, array $eventInit = [], array $options = []): void
    {
        $this->mainFrame()->dispatchEvent($selector, $type, $eventInit, $options);
    }

    public function textContent(string $selector, array $options = []): ?string
    {
        return $this->mainFrame()->textContent($selector, $options);
    }

    public function innerText(string $selector, array $options = []): string
    {
        return $this->mainFrame()->innerText($selector, $options);
    }

    public function innerHTML(string $selector, array $options = []): string
    {
        return $this->mainFrame()->innerHTML($selector, $options);
    }

    public function getAttribute(string $selector, string $name, array $options = []): ?string
    {
        return $this->mainFrame()->getAttribute($selector, $name, $options);
    }

    public function inputValue(string $selector, array $options = []): string
    {
        return $this->mainFrame()->inputValue($selector, $options);
    }

    public function isVisible(string $selector): bool
    {
        return $this->mainFrame()->isVisible($selector);
    }

    public function isHidden(string $selector): bool
    {
        return $this->mainFrame()->isHidden($selector);
    }

    public function isEnabled(string $selector, array $options = []): bool
    {
        return $this->mainFrame()->isEnabled($selector, $options);
    }

    public function isDisabled(string $selector, array $options = []): bool
    {
        return $this->mainFrame()->isDisabled($selector, $options);
    }

    public function isEditable(string $selector, array $options = []): bool
    {
        return $this->mainFrame()->isEditable($selector, $options);
    }

    public function isChecked(string $selector, array $options = []): bool
    {
        return $this->mainFrame()->isChecked($selector, $options);
    }

    public function waitForSelector(string $selector, array $options = []): ?ElementHandle
    {
        return $this->mainFrame()->waitForSelector($selector, $options);
    }

    public function evalOnSelector(string $selector, string $js, mixed $arg = null): mixed
    {
        return $this->mainFrame()->evalOnSelector($selector, $js, $arg);
    }

    public function evalOnSelectorAll(string $selector, string $js, mixed $arg = null): mixed
    {
        return $this->mainFrame()->evalOnSelectorAll($selector, $js, $arg);
    }

    // ------------------------------------------------------------ emulation

    public function setViewportSize(array $size): void
    {
        $this->viewport = ['width' => (int)$size['width'], 'height' => (int)$size['height']];
        $this->send('Emulation.setDeviceMetricsOverride', $this->metrics($this->viewport));
    }

    public function viewportSize(): ?array
    {
        return $this->viewport;
    }

    /** options: media (screen|print|null), colorScheme, reducedMotion, forcedColors */
    public function emulateMedia(array $options = []): void
    {
        foreach (['media', 'colorScheme', 'reducedMotion', 'forcedColors'] as $k) {
            if (array_key_exists($k, $options)) {
                $this->media[$k] = $options[$k];
            }
        }
        $this->sendAll('Emulation.setEmulatedMedia', $this->mediaParams());
    }

    public function setExtraHTTPHeaders(array $headers): void
    {
        $this->extraHeaders = $headers;
        $this->applyExtraHeaders();
    }

    /** @internal */
    public function applyExtraHeaders(): void
    {
        $h = array_merge($this->context->extraHTTPHeaders(), $this->extraHeaders);
        $this->sendAll('Network.setExtraHTTPHeaders', ['headers' => (object)$h]);
    }

    public function bringToFront(): void
    {
        $this->send('Page.bringToFront');
    }

    public function requestGC(): void
    {
        $this->send('HeapProfiler.collectGarbage', [], 0); // a full GC can take longer than an action timeout
    }

    public function newCDPSession(): CDPSession
    {
        return new CDPSession($this->t, $this->sessionId, $this->timeoutSeconds([]));
    }

    // ------------------------------------------------------------ capture

    /**
     * options: path, type (png|jpeg|webp), quality, fullPage, clip (x,y,width,height), omitBackground, scale (css|device), timeout
     * Returns image bytes.
     */
    public function screenshot(array $options = []): string
    {
        return $this->traced('Page', 'screenshot', array_intersect_key($options, array_flip(['type', 'fullPage', 'path'])), 'page.screenshot', fn() => $this->captureScreenshot($options));
    }

    private function captureScreenshot(array $options): string
    {
        $type = (string)($options['type'] ?? (isset($options['path']) && preg_match('/\.jpe?g$/i', (string)$options['path']) ? 'jpeg' : 'png'));
        $p = ['format' => $type, 'fromSurface' => true, 'captureBeyondViewport' => !empty($options['fullPage'])];
        if (isset($options['quality']) && $type !== 'png') {
            $p['quality'] = (int)$options['quality'];
        }
        $scale = ($options['scale'] ?? 'device') === 'css' ? 1 / (float)($this->context->options()['deviceScaleFactor'] ?? 1) : 1.0;
        if (!empty($options['fullPage'])) {
            $m = $this->send('Page.getLayoutMetrics');
            $size = (array)($m['cssContentSize'] ?? $m['contentSize']);
            $p['clip'] = ['x' => 0, 'y' => 0, 'width' => (float)$size['width'], 'height' => (float)$size['height'], 'scale' => $scale];
        } elseif (isset($options['clip'])) {
            $m = $this->send('Page.getLayoutMetrics');
            $vp = (array)($m['cssLayoutViewport'] ?? $m['layoutViewport']);
            $c = (array)$options['clip'];
            $p['clip'] = ['x' => (float)$c['x'] + (float)$vp['pageX'], 'y' => (float)$c['y'] + (float)$vp['pageY'], 'width' => (float)$c['width'], 'height' => (float)$c['height'], 'scale' => $scale];
        } elseif ($scale !== 1.0 && $this->viewport !== null) {
            $p['clip'] = ['x' => 0, 'y' => 0, 'width' => $this->viewport['width'], 'height' => $this->viewport['height'], 'scale' => $scale];
        }
        $transparent = !empty($options['omitBackground']);
        if ($transparent) {
            $this->send('Emulation.setDefaultBackgroundColorOverride', ['color' => ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 0]]);
        }
        try {
            $r = $this->send('Page.captureScreenshot', $p, $this->timeoutSeconds($options));
        } finally {
            if ($transparent) {
                $this->send('Emulation.setDefaultBackgroundColorOverride');
            }
        }
        $data = (string)base64_decode((string)$r['data']);
        if (isset($options['path'])) {
            $dir = dirname((string)$options['path']);
            if (!is_dir($dir)) {
                mkdir($dir, 0777, true);
            }
            file_put_contents((string)$options['path'], $data);
        }
        return $data;
    }

    /**
     * options: path, scale, displayHeaderFooter, headerTemplate, footerTemplate, printBackground, landscape,
     *          pageRanges, format (A4, Letter, ...), width, height, margin (top,right,bottom,left), preferCSSPageSize, tagged, outline
     */
    public function pdf(array $options = []): string
    {
        $formats = [
            'letter' => [8.5, 11], 'legal' => [8.5, 14], 'tabloid' => [11, 17], 'ledger' => [17, 11],
            'a0' => [33.1, 46.8], 'a1' => [23.4, 33.1], 'a2' => [16.54, 23.4], 'a3' => [11.7, 16.54],
            'a4' => [8.27, 11.7], 'a5' => [5.83, 8.27], 'a6' => [4.13, 5.83],
        ];
        $w = 8.5;
        $h = 11.0;
        if (isset($options['format'])) {
            $f = $formats[strtolower((string)$options['format'])] ?? null;
            if ($f === null) {
                throw new Exception('Unknown paper format: ' . $options['format']);
            }
            [$w, $h] = $f;
        } else {
            if (isset($options['width'])) {
                $w = Util::toInches($options['width']);
            }
            if (isset($options['height'])) {
                $h = Util::toInches($options['height']);
            }
        }
        $m = (array)($options['margin'] ?? []);
        $p = [
            'landscape' => !empty($options['landscape']),
            'displayHeaderFooter' => !empty($options['displayHeaderFooter']),
            'headerTemplate' => (string)($options['headerTemplate'] ?? ''),
            'footerTemplate' => (string)($options['footerTemplate'] ?? ''),
            'printBackground' => !empty($options['printBackground']),
            'scale' => (float)($options['scale'] ?? 1),
            'paperWidth' => (float)$w,
            'paperHeight' => (float)$h,
            'marginTop' => Util::toInches($m['top'] ?? 0),
            'marginBottom' => Util::toInches($m['bottom'] ?? 0),
            'marginLeft' => Util::toInches($m['left'] ?? 0),
            'marginRight' => Util::toInches($m['right'] ?? 0),
            'pageRanges' => (string)($options['pageRanges'] ?? ''),
            'preferCSSPageSize' => !empty($options['preferCSSPageSize']),
            'generateTaggedPDF' => !empty($options['tagged']),
            'generateDocumentOutline' => !empty($options['outline']),
        ];
        $r = $this->send('Page.printToPDF', $p, $this->timeoutSeconds($options));
        $data = (string)base64_decode((string)$r['data']);
        if (isset($options['path'])) {
            file_put_contents((string)$options['path'], $data);
        }
        return $data;
    }
}

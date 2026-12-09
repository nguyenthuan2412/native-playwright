<?php
namespace NativePlaywright;

final class BrowserType
{
    /** Low RAM / CPU defaults (Playwright's set + memory savers). */
    public const DEFAULT_ARGS = [
        '--headless',
        '--no-startup-window',
        '--no-first-run',
        '--no-default-browser-check',
        '--disable-gpu',
        '--in-process-gpu',
        '--disable-extensions',
        '--disable-component-extensions-with-background-pages',
        '--disable-component-update',
        '--disable-background-networking',
        '--disable-background-timer-throttling',
        '--disable-backgrounding-occluded-windows',
        '--disable-renderer-backgrounding',
        '--disable-breakpad',
        '--disable-crash-reporter',
        '--disable-client-side-phishing-detection',
        '--disable-sync',
        '--disable-default-apps',
        '--disable-dev-shm-usage',
        '--disable-hang-monitor',
        '--disable-ipc-flooding-protection',
        '--disable-popup-blocking',
        '--disable-prompt-on-repost',
        '--disable-field-trial-config',
        '--disable-search-engine-choice-screen',
        '--metrics-recording-only',
        '--mute-audio',
        '--password-store=basic',
        '--use-mock-keychain',
        '--hide-scrollbars',
        '--force-color-profile=srgb',
        '--no-service-autorun',
        '--export-tagged-pdf',
        '--allow-pre-commit-input',
    ];

    public const DISABLED_FEATURES = [
        'Translate', 'OptimizationHints', 'MediaRouter', 'DialMediaRouteProvider', 'InterestFeedContentSuggestions',
        'AutofillServerCommunication', 'BackForwardCache', 'PaintHolding', 'LensOverlay', 'HttpsUpgrades',
        'AcceptCHFrame', 'CertificateTransparencyComponentUpdater', 'ThirdPartyStoragePartitioning',
        'SpareRendererForSitePerProcess',
    ];

    /** @var list<\WeakReference> browsers launched by this process, closed on SIGINT/SIGTERM/SIGHUP */
    private static array $launched = [];
    /** @var array<int, bool> */
    private static array $signals = [];

    /**
     * Playwright's handleSIGINT/handleSIGTERM/handleSIGHUP (default true): on the signal, close launched browsers
     * (removing their temporary profiles), then let the signal terminate the process as usual.
     * CLI only, needs ext-pcntl; never installed inside Swoole coroutines or over a handler you set yourself.
     */
    private static function installSignalHandlers(Browser $browser, array $options): void
    {
        self::$launched[] = \WeakReference::create($browser);
        if (PHP_SAPI !== 'cli' || !function_exists('pcntl_signal') || Util::inCoroutine()) {
            return;
        }
        $wanted = [];
        if ($options['handleSIGINT'] ?? true) {
            $wanted[] = \SIGINT;
        }
        if ($options['handleSIGTERM'] ?? true) {
            $wanted[] = \SIGTERM;
        }
        if ($options['handleSIGHUP'] ?? true) {
            $wanted[] = \SIGHUP;
        }
        foreach ($wanted as $sig) {
            if (isset(self::$signals[$sig]) || pcntl_signal_get_handler($sig) !== \SIG_DFL) {
                continue;
            }
            self::$signals[$sig] = true;
            pcntl_async_signals(true);
            pcntl_signal($sig, static function (int $signo): void {
                foreach (self::$launched as $ref) {
                    $b = $ref->get();
                    if ($b !== null) {
                        try {
                            $b->close();
                        } catch (\Throwable $e) {
                        }
                    }
                }
                pcntl_signal($signo, \SIG_DFL);
                function_exists('posix_kill') ? posix_kill(getmypid(), $signo) : exit(128 + $signo);
            });
        }
    }

    public function name(): string
    {
        return 'chromium';
    }

    public function executablePath(): string
    {
        $env = getenv('NATIVE_PLAYWRIGHT_CHROME');
        if (is_string($env) && $env !== '') {
            return $env;
        }
        $candidates = [
            // chrome-headless-shell first: no browser UI processes, ~3x less RAM than full Chrome headless
            '/usr/lib/chromium/chromium-headless-shell',
            '/usr/bin/chromium-headless-shell',
            '/usr/bin/chrome-headless-shell',
            '/opt/google/chrome-headless-shell/chrome-headless-shell',
            '/usr/lib/chromium/chromium',
            '/usr/bin/chromium',
            '/usr/bin/chromium-browser',
            '/usr/bin/google-chrome',
            '/opt/google/chrome/chrome',
            '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
            '/Applications/Chromium.app/Contents/MacOS/Chromium',
        ];
        foreach ($candidates as $p) {
            if (is_file($p) && is_executable($p)) {
                return $p;
            }
        }
        throw new Exception('Chromium not found; set NATIVE_PLAYWRIGHT_CHROME or pass executablePath');
    }

    private function buildArgs(array $options): array
    {
        $ignore = $options['ignoreDefaultArgs'] ?? false;
        $args = [];
        if ($ignore !== true) {
            $skip = is_array($ignore) ? $ignore : [];
            foreach (self::DEFAULT_ARGS as $a) {
                if (!in_array($a, $skip, true)) {
                    $args[] = $a;
                }
            }
            if (($options['headless'] ?? true) === false) {
                $args = array_values(array_filter($args, static fn(string $a): bool => $a !== '--headless'));
            }
            $features = self::DISABLED_FEATURES;
            if ($options['siteIsolation'] ?? false) {
                // chrome-headless-shell does not isolate sites unless asked to
                $args[] = '--site-per-process';
            } else {
                // keep cross-origin iframes in-process: fewer processes, simpler frame handling
                $args[] = '--disable-site-isolation-trials';
                $features[] = 'IsolateOrigins';
                $features[] = 'site-per-process';
            }
            $args[] = '--disable-features=' . implode(',', $features);
            // keep the zygote: renderers forked from it share memory (--no-zygote cost ~12% more PSS, 5 pages)
        }
        if (!($options['chromiumSandbox'] ?? false)) {
            $args[] = '--no-sandbox';
        }
        if (isset($options['proxy']['server'])) {
            $args[] = '--proxy-server=' . $options['proxy']['server'];
            if (isset($options['proxy']['bypass'])) {
                $args[] = '--proxy-bypass-list=' . $options['proxy']['bypass'];
            }
        }
        foreach ((array)($options['args'] ?? []) as $a) {
            $args[] = (string)$a;
        }
        return $args;
    }

    /**
     * options: executablePath, channel (chrome|msedge|...), env (array, replaces the environment), args, ignoreDefaultArgs (bool|list), headless, timeout (ms), downloadsPath,
     *          proxy (['server','bypass']), chromiumSandbox, slowMo (ms), siteIsolation, swoole (bool, default auto),
     *          handleSIGINT/handleSIGTERM/handleSIGHUP (default true), tracesDir (spool trace resources to disk)
     */
    public function launch(array $options = []): Browser
    {
        return $this->start($options, '');
    }

    /** Installed browser for a Playwright channel: chrome, chrome-beta, chrome-dev, chrome-canary, msedge, msedge-beta, msedge-dev, chromium */
    public static function channelExecutable(string $channel): string
    {
        $mac = PHP_OS_FAMILY === 'Darwin';
        $paths = match ($channel) {
            'chrome' => $mac ? ['/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'] : ['/opt/google/chrome/chrome'],
            'chrome-beta' => $mac ? ['/Applications/Google Chrome Beta.app/Contents/MacOS/Google Chrome Beta'] : ['/opt/google/chrome-beta/chrome'],
            'chrome-dev' => $mac ? ['/Applications/Google Chrome Dev.app/Contents/MacOS/Google Chrome Dev'] : ['/opt/google/chrome-unstable/chrome'],
            'chrome-canary' => $mac ? ['/Applications/Google Chrome Canary.app/Contents/MacOS/Google Chrome Canary'] : [],
            'msedge' => $mac ? ['/Applications/Microsoft Edge.app/Contents/MacOS/Microsoft Edge'] : ['/opt/microsoft/msedge/msedge'],
            'msedge-beta' => $mac ? ['/Applications/Microsoft Edge Beta.app/Contents/MacOS/Microsoft Edge Beta'] : ['/opt/microsoft/msedge-beta/msedge'],
            'msedge-dev' => $mac ? ['/Applications/Microsoft Edge Dev.app/Contents/MacOS/Microsoft Edge Dev'] : ['/opt/microsoft/msedge-dev/msedge'],
            'chromium', 'chromium-headless-shell' => [(new BrowserType())->executablePath()],
            default => throw new Exception("Unsupported browser channel \"$channel\""),
        };
        foreach ($paths as $p) {
            if (is_file($p) && is_executable($p)) {
                return $p;
            }
        }
        throw new Exception("Chromium distribution '$channel' is not found" . ($paths !== [] ? ' at ' . implode(', ', $paths) : ' on this platform'));
    }

    private function start(array $options, string $userDataDir): Browser
    {
        $exe = isset($options['executablePath'])
            ? (string)$options['executablePath']
            : (isset($options['channel']) ? self::channelExecutable((string)$options['channel']) : $this->executablePath());
        $env = null;
        if (isset($options['env'])) {
            $env = [];
            foreach ((array)$options['env'] as $k => $v) {
                if ($v !== null && $v !== false) {
                    $env[(string)$k] = (string)$v;
                }
            }
        }
        $conn = new Connection($exe, $this->buildArgs($options), $userDataDir, $env);
        $swoole = $options['swoole'] ?? (extension_loaded('swoole') && \Swoole\Coroutine::getCid() > 0);
        $t = $swoole ? new SwooleTransport($conn) : new BlockingTransport($conn);
        $browser = new Browser($t, $conn, $options);
        try {
            $browser->initialize((float)($options['timeout'] ?? 30000) / 1000);
            self::installSignalHandlers($browser, $options);
        } catch (\Throwable $e) {
            $t->close();
            throw new Exception('browserType.launch: ' . $e->getMessage(), 0, $e);
        }
        return $browser;
    }

    /**
     * Attach to a running Chromium started with --remote-debugging-port (or any CDP endpoint).
     * $endpointURL: http(s)://host:port (resolved via /json/version) or the ws(s):// browser endpoint.
     * options: headers (handshake headers), timeout (ms), slowMo, swoole
     * Existing pages show up in contexts()[0]; close() disconnects and disposes only the contexts created here.
     */
    public function connectOverCDP(string $endpointURL, array $options = []): Browser
    {
        $timeout = (float)($options['timeout'] ?? 30000) / 1000;
        $headers = (array)($options['headers'] ?? []);
        $ws = $endpointURL;
        if (preg_match('#^https?://#i', $endpointURL) === 1) {
            $ws = (string)(self::cdpVersion($endpointURL, $headers, $timeout)['webSocketDebuggerUrl'] ?? '');
            if ($ws === '') {
                throw new Exception("browserType.connectOverCDP: no webSocketDebuggerUrl at $endpointURL/json/version");
            }
        }
        $conn = new WebSocketConnection($ws, $headers, $timeout);
        $swoole = $options['swoole'] ?? (extension_loaded('swoole') && \Swoole\Coroutine::getCid() > 0);
        $t = $swoole ? new SwooleTransport($conn) : new BlockingTransport($conn);
        $browser = new Browser($t, $conn, $options + ['_connected' => true]);
        try {
            $browser->useDefaultContext([]);
            $browser->initialize($timeout);
            $browser->waitForExistingPages($timeout);
        } catch (\Throwable $e) {
            $t->close();
            throw new Exception('browserType.connectOverCDP: ' . $e->getMessage(), 0, $e);
        }
        return $browser;
    }

    /**
     * GET <endpoint>/json/version of a Chromium started with --remote-debugging-port.
     * (The DevTools HTTP server keeps connections alive, so read exactly Content-Length bytes.)
     */
    public static function cdpVersion(string $endpointURL, array $headers = [], float $timeout = 30.0): array
    {
        $u = parse_url(rtrim($endpointURL, '/') . '/json/version');
        if (!is_array($u) || !isset($u['host'])) {
            throw new Exception("Invalid endpoint: $endpointURL");
        }
        $tls = ($u['scheme'] ?? 'http') === 'https';
        $port = (int)($u['port'] ?? ($tls ? 443 : 80));
        $sock = @stream_socket_client(($tls ? 'ssl' : 'tcp') . "://{$u['host']}:$port", $errno, $errstr, $timeout);
        if ($sock === false) {
            throw new Exception("Cannot connect to $endpointURL: $errstr");
        }
        stream_set_timeout($sock, (int)ceil($timeout));
        $req = "GET {$u['path']} HTTP/1.1\r\nHost: {$u['host']}:$port\r\nConnection: close\r\n";
        foreach ($headers as $k => $v) {
            $req .= "$k: $v\r\n";
        }
        fwrite($sock, $req . "\r\n");
        $head = '';
        while (!str_contains($head, "\r\n\r\n") && !feof($sock)) {
            $line = fgets($sock);
            if ($line === false) {
                break;
            }
            $head .= $line;
        }
        $len = preg_match('/content-length:\s*(\d+)/i', $head, $m) === 1 ? (int)$m[1] : -1;
        $body = '';
        while (!feof($sock) && ($len < 0 || strlen($body) < $len)) {
            $chunk = fread($sock, $len < 0 ? 8192 : $len - strlen($body));
            if ($chunk === false || $chunk === '') {
                break;
            }
            $body .= $chunk;
        }
        fclose($sock);
        $v = json_decode($body, true);
        if (!is_array($v)) {
            throw new Exception("Unexpected response from $endpointURL/json/version");
        }
        return $v;
    }

    /** Playwright's own server protocol is not CDP: use connectOverCDP() with a Chromium started with --remote-debugging-port. */
    public function connect(string $wsEndpoint, array $options = []): Browser
    {
        throw new Exception('browserType.connect() talks to a Playwright server, which speaks Playwright\'s own protocol. '
            . 'Start Chromium with --remote-debugging-port and use connectOverCDP() instead.');
    }

    /** Launch with a persistent profile; returns its (default) context. Options = launch + context options. */
    public function launchPersistentContext(string $userDataDir, array $options = []): BrowserContext
    {
        if (!is_dir($userDataDir)) {
            mkdir($userDataDir, 0777, true);
        }
        $browser = $this->start($options, (string)realpath($userDataDir));
        return $browser->useDefaultContext($options);
    }
}

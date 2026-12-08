<?php
namespace NativePlaywright;

/**
 * HTTP client with Playwright's APIRequestContext API.
 * Standalone (Playwright::request()->newContext()) it keeps its own cookie jar; from $context->request() it
 * shares cookies with the browser context in both directions.
 * Uses PHP's own stream wrapper (no ext-curl needed). Under Swoole, enable runtime hooks to make calls non-blocking.
 */
final class APIRequestContext
{
    private ?CookieJar $jar = null;
    private bool $disposed = false;

    /**
     * options: baseURL, extraHTTPHeaders, httpCredentials (['username','password','origin','send' => 'unauthorized'|'always']),
     *          ignoreHTTPSErrors, proxy (['server','username','password']), timeout (ms, default 30000), userAgent,
     *          storageState (array|path), maxRedirects (default 20), failOnStatusCode
     */
    public function __construct(private array $options = [], private ?BrowserContext $browserContext = null)
    {
        if ($browserContext === null) {
            $state = $options['storageState'] ?? null;
            if (is_string($state)) {
                $state = json_decode((string)file_get_contents($state), true);
            }
            $this->jar = new CookieJar((array)($state['cookies'] ?? []));
        }
    }

    /** options: params, headers, data, form, multipart, timeout, failOnStatusCode, ignoreHTTPSErrors, maxRedirects, maxRetries */
    public function get(string $url, array $options = []): APIResponse
    {
        return $this->fetch($url, ['method' => 'GET'] + $options);
    }

    public function head(string $url, array $options = []): APIResponse
    {
        return $this->fetch($url, ['method' => 'HEAD'] + $options);
    }

    public function post(string $url, array $options = []): APIResponse
    {
        return $this->fetch($url, ['method' => 'POST'] + $options);
    }

    public function put(string $url, array $options = []): APIResponse
    {
        return $this->fetch($url, ['method' => 'PUT'] + $options);
    }

    public function patch(string $url, array $options = []): APIResponse
    {
        return $this->fetch($url, ['method' => 'PATCH'] + $options);
    }

    public function delete(string $url, array $options = []): APIResponse
    {
        return $this->fetch($url, ['method' => 'DELETE'] + $options);
    }

    /**
     * @param string|Request $urlOrRequest
     * options: method, params (array|string), headers, data (string|array -> JSON), form (array), multipart (array; files as
     *          ['name'=>, 'mimeType'=>, 'buffer'=>]), timeout (ms), failOnStatusCode, ignoreHTTPSErrors, maxRedirects, maxRetries
     */
    public function fetch(string|Request $urlOrRequest, array $options = []): APIResponse
    {
        if ($this->disposed) {
            throw new Exception('apiRequestContext.fetch: Request context disposed.');
        }
        $o = $this->options;
        if ($urlOrRequest instanceof Request) {
            $url = $urlOrRequest->url();
            $options += ['method' => $urlOrRequest->method(), 'headers' => $urlOrRequest->headers()];
            if (!isset($options['data']) && $urlOrRequest->postData() !== null) {
                $options['data'] = $urlOrRequest->postData();
            }
        } else {
            $url = Util::resolveUrl((string)($o['baseURL'] ?? ''), $urlOrRequest);
        }
        $method = strtoupper((string)($options['method'] ?? 'GET'));
        if (isset($options['params'])) {
            $q = is_array($options['params']) ? http_build_query(array_map(static fn($v) => is_bool($v) ? ($v ? 'true' : 'false') : $v, $options['params'])) : ltrim((string)$options['params'], '?');
            if ($q !== '') {
                $url .= (str_contains($url, '?') ? '&' : '?') . $q;
            }
        }

        $headers = ['user-agent' => (string)($o['userAgent'] ?? ($this->browserContext?->browser()->defaultUserAgent() ?: 'NativePlaywright/' . phpversion('native_playwright'))),
            'accept' => '*/*', 'accept-encoding' => 'gzip, deflate'];
        foreach ((array)($o['extraHTTPHeaders'] ?? []) as $k => $v) {
            $headers[strtolower((string)$k)] = (string)$v;
        }
        foreach ((array)($options['headers'] ?? []) as $k => $v) {
            $headers[strtolower((string)$k)] = (string)$v;
        }
        [$body, $contentType] = self::encodeBody($options);
        if ($contentType !== '' && !isset($headers['content-type'])) {
            $headers['content-type'] = $contentType;
        }
        $cred = isset($o['httpCredentials']) ? (array)$o['httpCredentials'] : null;
        if ($cred !== null && ($cred['send'] ?? 'unauthorized') === 'always' && self::credentialsApply($cred, $url)) {
            $headers['authorization'] = 'Basic ' . base64_encode($cred['username'] . ':' . $cred['password']);
        }

        $timeout = (float)($options['timeout'] ?? $o['timeout'] ?? 30000) / 1000;
        $maxRedirects = (int)($options['maxRedirects'] ?? $o['maxRedirects'] ?? 20);
        $ignoreTls = (bool)($options['ignoreHTTPSErrors'] ?? $o['ignoreHTTPSErrors'] ?? false);
        $maxRetries = (int)($options['maxRetries'] ?? 0);

        $redirects = 0;
        $authRetried = false;
        while (true) {
            $resp = null;
            for ($attempt = 0; ; $attempt++) {
                try {
                    $resp = $this->send($method, $url, $headers, $body, $timeout, $ignoreTls);
                    break;
                } catch (Exception $e) {
                    if ($attempt >= $maxRetries || !str_contains($e->getMessage(), 'reset')) {
                        throw $e;
                    }
                }
            }
            [$status, $statusText, $respHeaders, $respBody] = $resp;
            $this->storeCookies($respHeaders, $url);
            if ($status === 401 && $cred !== null && !$authRetried && !isset($headers['authorization']) && self::credentialsApply($cred, $url)) {
                $authRetried = true;
                $headers['authorization'] = 'Basic ' . base64_encode($cred['username'] . ':' . $cred['password']);
                continue;
            }
            $location = '';
            foreach ($respHeaders as $h) {
                if (strcasecmp($h['name'], 'location') === 0) {
                    $location = $h['value'];
                }
            }
            if (in_array($status, [301, 302, 303, 307, 308], true) && $location !== '' && $maxRedirects > 0) {
                if (++$redirects > $maxRedirects) {
                    throw new Exception('apiRequestContext.fetch: Max redirect count exceeded');
                }
                $url = Util::resolveUrl($url, $location);
                if ($status === 303 || (($status === 301 || $status === 302) && $method === 'POST')) {
                    $method = 'GET';
                    $body = '';
                    unset($headers['content-type'], $headers['content-length']);
                }
                continue;
            }
            $response = new APIResponse($url, $status, $statusText, $respHeaders, $method === 'HEAD' ? '' : $respBody);
            if (($options['failOnStatusCode'] ?? $o['failOnStatusCode'] ?? false) && !$response->ok()) {
                throw new Exception("apiRequestContext.fetch: $status $statusText");
            }
            return $response;
        }
    }

    private static function credentialsApply(array $cred, string $url): bool
    {
        if (empty($cred['origin'])) {
            return true;
        }
        $p = parse_url($url);
        $origin = ($p['scheme'] ?? '') . '://' . ($p['host'] ?? '') . (isset($p['port']) ? ':' . $p['port'] : '');
        return strcasecmp(rtrim((string)$cred['origin'], '/'), $origin) === 0;
    }

    /** @return array{0:string,1:string} body, content-type */
    private static function encodeBody(array $options): array
    {
        if (isset($options['multipart'])) {
            $boundary = '----NativePlaywright' . bin2hex(random_bytes(8));
            $out = '';
            foreach ((array)$options['multipart'] as $name => $v) {
                $out .= "--$boundary\r\n";
                if (is_array($v) && (isset($v['buffer']) || isset($v['name']))) {
                    $fname = str_replace('"', '%22', (string)($v['name'] ?? 'file'));
                    $out .= "Content-Disposition: form-data; name=\"$name\"; filename=\"$fname\"\r\n"
                        . 'Content-Type: ' . (string)($v['mimeType'] ?? 'application/octet-stream') . "\r\n\r\n"
                        . (string)($v['buffer'] ?? '') . "\r\n";
                } else {
                    $out .= "Content-Disposition: form-data; name=\"$name\"\r\n\r\n" . (string)$v . "\r\n";
                }
            }
            return [$out . "--$boundary--\r\n", "multipart/form-data; boundary=$boundary"];
        }
        if (isset($options['form'])) {
            return [http_build_query((array)$options['form']), 'application/x-www-form-urlencoded'];
        }
        if (array_key_exists('data', $options) && $options['data'] !== null) {
            $d = $options['data'];
            if (is_string($d)) {
                return [$d, json_decode($d) !== null || $d === 'null' ? 'application/json' : 'text/plain'];
            }
            return [(string)json_encode($d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'application/json'];
        }
        return ['', ''];
    }

    /** @return array{0:int,1:string,2:list<array{name:string,value:string}>,3:string} */
    private function send(string $method, string $url, array $headers, string $body, float $timeout, bool $ignoreTls): array
    {
        $cookies = $this->cookiesFor($url);
        if ($cookies !== []) {
            $headers['cookie'] = implode('; ', array_map(static fn(array $c): string => $c['name'] . '=' . $c['value'], $cookies));
        }
        if (Util::inCoroutine() && class_exists('Swoole\\Coroutine\\Http\\Client')) {
            return $this->sendSwoole($method, $url, $headers, $body, $timeout, $ignoreTls);
        }
        $headers['connection'] = 'close';
        if ($body !== '') {
            $headers['content-length'] = (string)strlen($body);
        }
        $lines = [];
        foreach ($headers as $k => $v) {
            $lines[] = $k . ': ' . $v;
        }
        $http = [
            'method' => $method, 'header' => implode("\r\n", $lines), 'content' => $body, 'ignore_errors' => true,
            'follow_location' => 0, 'timeout' => $timeout > 0 ? $timeout : 3600, 'protocol_version' => 1.1,
        ];
        $proxy = $this->options['proxy'] ?? null;
        if (is_array($proxy) && isset($proxy['server'])) {
            $http['proxy'] = 'tcp://' . preg_replace('#^[a-z]+://#i', '', (string)$proxy['server']);
            $http['request_fulluri'] = true;
            if (isset($proxy['username'])) {
                $http['header'] .= "\r\nproxy-authorization: Basic " . base64_encode($proxy['username'] . ':' . ($proxy['password'] ?? ''));
            }
        }
        $ctx = stream_context_create([
            'http' => $http,
            'ssl' => ['verify_peer' => !$ignoreTls, 'verify_peer_name' => !$ignoreTls, 'allow_self_signed' => $ignoreTls],
        ]);
        $fp = @fopen($url, 'rb', false, $ctx);
        if ($fp === false) {
            $err = error_get_last();
            throw new Exception('apiRequestContext.fetch: ' . preg_replace('/^fopen\([^)]*\): /', '', (string)($err['message'] ?? 'request failed')) . " ($url)");
        }
        $meta = stream_get_meta_data($fp);
        $raw = stream_get_contents($fp);
        fclose($fp);
        $status = 0;
        $statusText = '';
        $out = [];
        foreach ((array)($meta['wrapper_data'] ?? []) as $line) {
            $line = (string)$line;
            if (preg_match('#^HTTP/\S+\s+(\d+)\s*(.*)$#', $line, $m) === 1) {
                $status = (int)$m[1];
                $statusText = trim($m[2]);
                $out = [];
                continue;
            }
            $kv = explode(':', $line, 2);
            if (count($kv) === 2) {
                $out[] = ['name' => trim($kv[0]), 'value' => trim($kv[1])];
            }
        }
        $data = (string)$raw;
        foreach ($out as $h) {
            if (strcasecmp($h['name'], 'content-encoding') === 0) {
                $enc = strtolower($h['value']);
                if (($enc === 'gzip' || $enc === 'x-gzip') && str_starts_with($data, "\x1f\x8b")) {
                    $dec = @gzdecode($data);
                    $data = $dec !== false ? $dec : $data;
                } elseif ($enc === 'deflate' && $data !== '') {
                    $dec = @gzuncompress($data);
                    if ($dec === false) {
                        $dec = @gzinflate($data);
                    }
                    $data = $dec !== false ? $dec : $data;
                }
            }
        }
        return [$status, $statusText, $out, $data];
    }

    /** Inside a coroutine: Swoole's coroutine HTTP client (never blocks the worker, with or without runtime hooks). */
    private function sendSwoole(string $method, string $url, array $headers, string $body, float $timeout, bool $ignoreTls): array
    {
        $u = parse_url($url);
        if (!is_array($u) || !isset($u['host'])) {
            throw new Exception("apiRequestContext.fetch: invalid URL $url");
        }
        $ssl = ($u['scheme'] ?? 'http') === 'https';
        $port = (int)($u['port'] ?? ($ssl ? 443 : 80));
        $client = new \Swoole\Coroutine\Http\Client((string)$u['host'], $port, $ssl);
        $set = ['timeout' => $timeout > 0 ? $timeout : -1, 'keep_alive' => false, 'ssl_verify_peer' => !$ignoreTls, 'ssl_allow_self_signed' => $ignoreTls];
        if ($ssl) {
            $set['ssl_host_name'] = (string)$u['host'];
        }
        $proxy = $this->options['proxy'] ?? null;
        if (is_array($proxy) && isset($proxy['server'])) {
            $pp = parse_url(str_contains((string)$proxy['server'], '://') ? (string)$proxy['server'] : 'http://' . $proxy['server']);
            $set['http_proxy_host'] = (string)($pp['host'] ?? '');
            $set['http_proxy_port'] = (int)($pp['port'] ?? 80);
            if (isset($proxy['username'])) {
                $set['http_proxy_user'] = (string)$proxy['username'];
                $set['http_proxy_password'] = (string)($proxy['password'] ?? '');
            }
        }
        $client->set($set);
        $client->setMethod($method);
        $client->setHeaders($headers);
        if ($body !== '') {
            $client->setData($body);
        }
        $path = ($u['path'] ?? '/') . (isset($u['query']) ? '?' . $u['query'] : '');
        $ok = $client->execute($path);
        if ($ok === false || $client->statusCode < 0) {
            $msg = (string)$client->errMsg;
            $client->close();
            throw new Exception("apiRequestContext.fetch: $msg ($url)");
        }
        $out = [];
        foreach ((array)$client->headers as $k => $v) {
            if (strtolower((string)$k) === 'set-cookie') {
                continue;
            }
            $out[] = ['name' => (string)$k, 'value' => (string)$v];
        }
        foreach ((array)($client->set_cookie_headers ?? []) as $c) {
            $out[] = ['name' => 'set-cookie', 'value' => (string)$c];
        }
        $status = (int)$client->statusCode;
        $data = (string)$client->body;
        $client->close();
        return [$status, self::reason($status), $out, $data];
    }

    private static function reason(int $s): string
    {
        return [200 => 'OK', 201 => 'Created', 204 => 'No Content', 301 => 'Moved Permanently', 302 => 'Found', 303 => 'See Other',
            304 => 'Not Modified', 307 => 'Temporary Redirect', 308 => 'Permanent Redirect', 400 => 'Bad Request', 401 => 'Unauthorized',
            403 => 'Forbidden', 404 => 'Not Found', 405 => 'Method Not Allowed', 409 => 'Conflict', 422 => 'Unprocessable Entity',
            429 => 'Too Many Requests', 500 => 'Internal Server Error', 502 => 'Bad Gateway', 503 => 'Service Unavailable', 504 => 'Gateway Timeout'][$s] ?? '';
    }

    private function cookiesFor(string $url): array
    {
        if ($this->jar !== null) {
            return $this->jar->forUrl($url);
        }
        return $this->browserContext !== null ? $this->browserContext->cookies($url) : [];
    }

    /** @param list<array{name:string,value:string}> $headers */
    private function storeCookies(array $headers, string $url): void
    {
        $add = [];
        foreach ($headers as $h) {
            if (strcasecmp($h['name'], 'set-cookie') !== 0) {
                continue;
            }
            $c = CookieJar::parseSetCookie($h['value'], $url);
            if ($c === null) {
                continue;
            }
            if ($this->jar !== null) {
                $this->jar->set($c);
                continue;
            }
            $p = parse_url($url);
            $bc = ['name' => $c['name'], 'value' => $c['value'], 'path' => $c['path'], 'httpOnly' => $c['httpOnly'], 'secure' => $c['secure'], 'sameSite' => $c['sameSite']];
            if (str_starts_with($c['domain'], '.')) {
                $bc['domain'] = $c['domain'];
            } else {
                $bc['url'] = ($p['scheme'] ?? 'http') . '://' . ($p['host'] ?? '') . (isset($p['port']) ? ':' . $p['port'] : '') . $c['path'];
                unset($bc['path']);
            }
            if ($c['expires'] !== -1) {
                $bc['expires'] = $c['expires'];
            }
            $add[] = $bc;
        }
        if ($add !== [] && $this->browserContext !== null) {
            $this->browserContext->addCookies($add);
        }
    }

    /** options: path. Returns ['cookies' => [...], 'origins' => [...]] */
    public function storageState(array $options = []): array
    {
        $state = $this->browserContext !== null
            ? $this->browserContext->storageState()
            : ['cookies' => $this->jar?->all() ?? [], 'origins' => []];
        if (isset($options['path'])) {
            file_put_contents((string)$options['path'], json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }
        return $state;
    }

    public function dispose(): void
    {
        $this->disposed = true;
    }
}

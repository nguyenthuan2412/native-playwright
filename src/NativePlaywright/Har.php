<?php
namespace NativePlaywright;

/**
 * HAR 1.2 recording (context option recordHar, routeFromHAR(update: true)) and replay (routeFromHAR).
 * A path ending in .zip stores the HAR plus response bodies as separate files (content "attach", needs ext-zip).
 */
final class Har
{
    /** @var list<array> */
    private array $entries = [];
    /** @var array<string, array> pageref => page entry */
    private array $pages = [];
    /** @var array<string, string> attachment file => body */
    private array $attachments = [];
    private int $pageSeq = 0;
    /** @internal recordings still fetching their body */
    public int $pending = 0;

    /**
     * options: path, content ('embed'|'attach'|'omit'), mode ('full'|'minimal'), urlFilter (glob, "/regex/" or Closure)
     */
    public function __construct(private array $options, private string $baseURL = '')
    {
        if (!isset($this->options['content'])) {
            $this->options['content'] = str_ends_with((string)$options['path'], '.zip') ? 'attach' : 'embed';
        }
        if (!empty($options['omitContent'])) {
            $this->options['content'] = 'omit';
        }
    }

    private static function iso(float $t): string
    {
        $dt = \DateTime::createFromFormat('U.u', sprintf('%.6F', $t));
        return $dt === false ? gmdate('Y-m-d\TH:i:s.000\Z') : $dt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }

    public function pageRef(Page $page): string
    {
        $id = spl_object_id($page);
        $key = 'page@' . $id;
        if (!isset($this->pages[$key])) {
            $this->pages[$key] = [
                'startedDateTime' => self::iso(microtime(true)),
                'id' => 'page@' . (++$this->pageSeq),
                'title' => '',
                'pageTimings' => ['onContentLoad' => -1, 'onLoad' => -1],
            ];
        }
        return $this->pages[$key]['id'];
    }

    /** @internal called by Page when a request is done */
    public function record(Page $page, Request $req): void
    {
        $entry = $this->buildEntry($page, $req);
        if ($entry !== null) {
            $this->entries[] = $entry;
        }
    }

    /** @internal attachments collected in 'attach' mode: file => body */
    public function takeAttachments(): array
    {
        $a = $this->attachments;
        $this->attachments = [];
        return $a;
    }

    /** @internal one HAR entry for a finished request (null when filtered out) */
    public function buildEntry(Page $page, Request $req): ?array
    {
        if (isset($this->options['_page']) && $this->options['_page'] !== spl_object_id($page)) {
            return null;
        }
        $filter = $this->options['urlFilter'] ?? null;
        if ($filter !== null && !Util::urlMatches($filter, $req->url(), $this->baseURL)) {
            return null;
        }
        $resp = $req->response();
        $minimal = ($this->options['mode'] ?? 'full') === 'minimal';
        $query = [];
        parse_str((string)parse_url($req->url(), PHP_URL_QUERY), $q);
        foreach ($q as $k => $v) {
            $query[] = ['name' => (string)$k, 'value' => is_array($v) ? json_encode($v) : (string)$v];
        }
        $reqHeaders = $req->headersArray();
        $request = [
            'method' => $req->method(),
            'url' => $req->url(),
            'httpVersion' => 'HTTP/1.1',
            'cookies' => [],
            'headers' => $reqHeaders,
            'queryString' => $query,
            'headersSize' => -1,
            'bodySize' => strlen((string)$req->postData()),
        ];
        if ($req->postData() !== null && $req->postData() !== '') {
            $request['postData'] = ['mimeType' => (string)($req->headerValue('content-type') ?? ''), 'text' => (string)$req->postData()];
        }
        $content = ['size' => 0, 'mimeType' => 'x-unknown'];
        $status = 0;
        $statusText = '';
        $respHeaders = [];
        $redirect = '';
        if ($resp !== null) {
            $status = $resp->status();
            $statusText = $resp->statusText();
            $respHeaders = $resp->headersArray();
            $redirect = (string)($resp->headerValue('location') ?? '');
            $mime = (string)($resp->headerValue('content-type') ?? 'x-unknown');
            $content = ['size' => $resp->encodedLength, 'mimeType' => $mime];
            if (($this->options['content'] ?? 'embed') !== 'omit' && $req->redirectedTo() === null && $req->failure() === null && $status !== 204 && !($status >= 300 && $status < 400)) {
                try {
                    $body = $resp->body();
                    $content['size'] = strlen($body);
                    if ($this->options['content'] === 'attach') {
                        $file = sha1($body) . '.' . (self::extension($mime));
                        $this->attachments[$file] = $body;
                        $content['_file'] = $file;
                    } elseif (self::isText($mime)) {
                        $content['text'] = $body;
                    } else {
                        $content['text'] = base64_encode($body);
                        $content['encoding'] = 'base64';
                    }
                } catch (\Throwable $e) {
                }
            }
        }
        $time = $req->endTime > 0 ? ($req->endTime - $req->startTime) * 1000 : 0;
        $entry = [
            'startedDateTime' => self::iso($req->startTime),
            'time' => round($time, 3),
            'request' => $request,
            'response' => [
                'status' => $status,
                'statusText' => $statusText,
                'httpVersion' => 'HTTP/1.1',
                'cookies' => [],
                'headers' => $respHeaders,
                'content' => $content,
                'redirectURL' => $redirect,
                'headersSize' => -1,
                'bodySize' => (int)$content['size'],
            ],
            'cache' => (object)[],
            'timings' => ['send' => 0, 'wait' => round($time, 3), 'receive' => 0],
        ];
        if (!$minimal) {
            $entry['pageref'] = $this->pageRef($page);
            $addr = $resp?->serverAddr();
            if ($addr !== null) {
                $entry['serverIPAddress'] = $addr['ipAddress'];
            }
        }
        return $entry;
    }

    private static function isText(string $mime): bool
    {
        return (bool)preg_match('#^text/|json|javascript|xml|svg|x-www-form-urlencoded#i', $mime);
    }

    private static function extension(string $mime): string
    {
        $m = strtolower(trim(explode(';', $mime)[0]));
        return match ($m) {
            'text/html' => 'html', 'text/css' => 'css', 'application/javascript', 'text/javascript' => 'js',
            'application/json' => 'json', 'image/png' => 'png', 'image/jpeg' => 'jpeg', 'image/gif' => 'gif',
            'image/svg+xml' => 'svg', 'image/webp' => 'webp', 'text/plain' => 'txt', default => 'dat',
        };
    }

    public function save(): void
    {
        $har = ['log' => [
            'version' => '1.2',
            'creator' => ['name' => 'Native Playwright', 'version' => (string)phpversion('native_playwright')],
            'browser' => ['name' => 'chromium', 'version' => ''],
            'pages' => ($this->options['mode'] ?? 'full') === 'minimal' ? [] : array_values($this->pages),
            'entries' => $this->entries,
        ]];
        $json = (string)json_encode($har, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        $path = (string)$this->options['path'];
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        if (str_ends_with($path, '.zip')) {
            if (!class_exists('ZipArchive')) {
                throw new Exception('Saving a HAR as .zip needs the zip extension');
            }
            $zip = new \ZipArchive();
            $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            $zip->addFromString('har.har', $json);
            foreach ($this->attachments as $name => $body) {
                $zip->addFromString($name, $body);
            }
            $zip->close();
            return;
        }
        file_put_contents($path, $json);
    }

    // ------------------------------------------------------------ replay

    /** @return array{0: list<array>, 1: \Closure(string): ?string} entries and an attachment loader */
    public static function load(string $path): array
    {
        if (str_ends_with($path, '.zip')) {
            if (!class_exists('ZipArchive')) {
                throw new Exception('Reading a .zip HAR needs the zip extension');
            }
            $zip = new \ZipArchive();
            if ($zip->open($path) !== true) {
                throw new Exception("Cannot open $path");
            }
            $name = '';
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $n = (string)$zip->getNameIndex($i);
                if (str_ends_with($n, '.har')) {
                    $name = $n;
                }
            }
            $har = json_decode((string)$zip->getFromName($name), true);
            $files = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $n = (string)$zip->getNameIndex($i);
                $files[$n] = (string)$zip->getFromIndex($i);
            }
            $zip->close();
            return [(array)($har['log']['entries'] ?? []), static fn(string $f): ?string => $files[$f] ?? null];
        }
        $har = json_decode((string)file_get_contents($path), true);
        if (!is_array($har)) {
            throw new Exception("Invalid HAR file: $path");
        }
        $dir = dirname($path);
        return [(array)($har['log']['entries'] ?? []), static fn(string $f): ?string => is_file("$dir/$f") ? (string)file_get_contents("$dir/$f") : null];
    }

    /** Build the route handler used by routeFromHAR(). */
    public static function router(string $path, array $options): \Closure
    {
        [$entries, $attachment] = self::load($path);
        $notFound = (string)($options['notFound'] ?? 'abort');
        return static function (Route $route, Request $req) use ($entries, $attachment, $notFound): void {
            $best = null;
            foreach ($entries as $e) {
                $r = (array)$e['request'];
                if (strcasecmp((string)$r['method'], $req->method()) !== 0 || (string)$r['url'] !== $req->url()) {
                    continue;
                }
                if ($best === null) {
                    $best = $e;
                }
                if ((string)($r['postData']['text'] ?? '') === (string)$req->postData()) {
                    $best = $e;
                    break;
                }
            }
            if ($best === null) {
                $notFound === 'fallback' ? $route->fallback() : $route->abort();
                return;
            }
            $resp = (array)$best['response'];
            $status = (int)($resp['status'] ?? 0);
            if ($status < 100 || $status > 999) {
                $route->abort(); // recorded without a response (failed, or still pending when the HAR was written)
                return;
            }
            $c = (array)($resp['content'] ?? []);
            $body = '';
            if (isset($c['_file'])) {
                $body = (string)$attachment((string)$c['_file']);
            } elseif (isset($c['text'])) {
                $body = ($c['encoding'] ?? '') === 'base64' ? (string)base64_decode((string)$c['text']) : (string)$c['text'];
            }
            $headers = [];
            foreach ((array)($resp['headers'] ?? []) as $h) {
                $k = strtolower((string)$h['name']);
                if (in_array($k, ['content-encoding', 'content-length', 'transfer-encoding'], true)) {
                    continue;
                }
                $headers[$k] = isset($headers[$k]) ? $headers[$k] . "\n" . $h['value'] : (string)$h['value'];
            }
            $route->fulfill(['status' => $status, 'headers' => $headers, 'body' => $body]);
        };
    }
}

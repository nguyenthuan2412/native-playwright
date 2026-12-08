<?php
namespace NativePlaywright;

/** In-memory cookie store for a standalone APIRequestContext (same cookie shape as BrowserContext::cookies()). */
final class CookieJar
{
    /** @var list<array> */
    private array $cookies = [];

    public function __construct(array $cookies = [])
    {
        foreach ($cookies as $c) {
            $this->set((array)$c);
        }
    }

    public function set(array $c): void
    {
        $c += ['path' => '/', 'expires' => -1, 'httpOnly' => false, 'secure' => false, 'sameSite' => 'Lax'];
        $this->cookies = array_values(array_filter($this->cookies, static fn(array $x): bool =>
            !($x['name'] === $c['name'] && strcasecmp($x['domain'], $c['domain']) === 0 && $x['path'] === $c['path'])));
        if ($c['expires'] === -1 || $c['expires'] > time()) {
            $this->cookies[] = $c;
        }
    }

    /** @return list<array> */
    public function all(): array
    {
        $now = time();
        $this->cookies = array_values(array_filter($this->cookies, static fn(array $c): bool => $c['expires'] === -1 || $c['expires'] > $now));
        return $this->cookies;
    }

    /** Cookies to send to $url (RFC 6265 domain/path/secure matching). */
    public function forUrl(string $url): array
    {
        return array_values(array_filter($this->all(), static fn(array $c): bool => self::matches($c, $url)));
    }

    public static function matches(array $c, string $url): bool
    {
        $p = parse_url($url);
        if (!is_array($p) || !isset($p['host'])) {
            return false;
        }
        $host = strtolower((string)$p['host']);
        $domain = strtolower(ltrim((string)$c['domain'], '.'));
        $hostOnly = !str_starts_with((string)$c['domain'], '.');
        if ($host !== $domain && ($hostOnly || !str_ends_with($host, '.' . $domain))) {
            return false;
        }
        $path = (string)($p['path'] ?? '/');
        $cp = (string)$c['path'];
        if ($path !== $cp && !str_starts_with($path, rtrim($cp, '/') . '/')) {
            return false;
        }
        if (!empty($c['secure']) && ($p['scheme'] ?? '') !== 'https' && !in_array($host, ['localhost', '127.0.0.1'], true)) {
            return false;
        }
        return true;
    }

    /** Parse one Set-Cookie header received from $url. */
    public static function parseSetCookie(string $header, string $url): ?array
    {
        $parts = explode(';', $header);
        $nv = explode('=', (string)array_shift($parts), 2);
        if (count($nv) < 2 || trim($nv[0]) === '') {
            return null;
        }
        $u = parse_url($url);
        $host = strtolower((string)($u['host'] ?? ''));
        $path = (string)($u['path'] ?? '/');
        $c = [
            'name' => trim($nv[0]),
            'value' => trim($nv[1]),
            'domain' => $host,
            'path' => substr($path, 0, (int)strrpos($path, '/')) ?: '/',
            'expires' => -1,
            'httpOnly' => false,
            'secure' => false,
            'sameSite' => 'Lax',
        ];
        foreach ($parts as $attr) {
            $kv = explode('=', trim($attr), 2);
            $k = strtolower(trim($kv[0]));
            $v = trim($kv[1] ?? '');
            switch ($k) {
                case 'domain':
                    if ($v !== '') {
                        $c['domain'] = '.' . ltrim(strtolower($v), '.');
                    }
                    break;
                case 'path':
                    if ($v !== '' && $v[0] === '/') {
                        $c['path'] = $v;
                    }
                    break;
                case 'expires':
                    $t = strtotime($v);
                    if ($t !== false && $c['expires'] === -1) {
                        $c['expires'] = $t;
                    }
                    break;
                case 'max-age':
                    $c['expires'] = time() + (int)$v;
                    break;
                case 'secure':
                    $c['secure'] = true;
                    break;
                case 'httponly':
                    $c['httpOnly'] = true;
                    break;
                case 'samesite':
                    $c['sameSite'] = ucfirst(strtolower($v));
                    break;
            }
        }
        return $c;
    }
}

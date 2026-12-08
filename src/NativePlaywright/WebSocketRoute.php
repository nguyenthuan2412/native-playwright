<?php
namespace NativePlaywright;

/**
 * An intercepted WebSocket (Playwright WebSocketRoute).
 *
 *   $page->routeWebSocket('ws://example.com/chat', function (WebSocketRoute $ws) {
 *       $ws->onMessage(fn(string $m) => $ws->send($m === 'ping' ? 'pong' : $m));      // mock the server
 *   });
 *   $page->routeWebSocket('**\/live', function (WebSocketRoute $ws) {
 *       $server = $ws->connectToServer();                                             // proxy to the real server
 *       $ws->onMessage(fn(string $m) => $server->send(strtoupper($m)));
 *   });
 *
 * The page side ($ws) talks to the page; connectToServer() returns the server side. Without an onMessage()
 * handler, messages flow straight through to the other side.
 */
final class WebSocketRoute
{
    private ?\Closure $messageHandler = null;
    private ?\Closure $closeHandler = null;
    private ?WebSocketRoute $server = null;
    public bool $routed = false;

    /** @internal */
    public function __construct(private Frame $frame, private int $id, private string $url, private bool $isServer = false, private ?WebSocketRoute $pageSide = null)
    {
    }

    public function url(): string
    {
        return $this->url;
    }

    /** @internal */
    public function command(array $cmd): void
    {
        try {
            $this->frame->evaluate('([id, c]) => window.__pwliteWS && window.__pwliteWS.toPage(id, c)', [$this->id, $cmd]);
        } catch (Exception $e) {
        }
    }

    private static function encode(string $message, bool $binary): array
    {
        return $binary ? ['data' => base64_encode($message), 'binary' => true] : ['data' => $message, 'binary' => false];
    }

    /** Handle messages coming from this side (page or server) instead of forwarding them. */
    public function onMessage(\Closure $handler): void
    {
        $this->messageHandler = $handler;
        if ($this->routed) {
            $this->command(['type' => 'intercept'] + ($this->isServer ? ['server' => true] : ['page' => true]));
        }
    }

    /** $handler(?int $code, ?string $reason). Without it, closing one side closes the other. */
    public function onClose(\Closure $handler): void
    {
        $this->closeHandler = $handler;
    }

    /** Send a message to this side (the page, or the server for the server side). */
    public function send(string $message, bool $binary = false): void
    {
        $this->command(['type' => $this->isServer ? 'server-send' : 'message'] + self::encode($message, $binary));
    }

    /** options: code (int), reason (string) */
    public function close(array $options = []): void
    {
        $this->command(['type' => $this->isServer ? 'server-close' : 'close', 'code' => (int)($options['code'] ?? 1000), 'reason' => (string)($options['reason'] ?? '')]);
    }

    /** Connect the intercepted page socket to the real server; returns the server side. */
    public function connectToServer(): WebSocketRoute
    {
        if ($this->isServer) {
            throw new Exception('connectToServer() must be called on the page side');
        }
        if ($this->server === null) {
            $this->server = new WebSocketRoute($this->frame, $this->id, $this->url, true, $this);
            if ($this->routed) {
                $this->command(['type' => 'connect']);
            }
        }
        return $this->server;
    }

    /** @internal flags for the page script once the route handler returned */
    public function routedCommand(): array
    {
        $this->routed = true;
        if ($this->server !== null) {
            $this->server->routed = true;
        }
        return [
            'type' => 'routed',
            'interceptPage' => $this->messageHandler !== null,
            'interceptServer' => $this->server?->messageHandler !== null,
            'connect' => $this->server !== null,
        ];
    }

    /** @internal a message/close coming from the page script */
    public function dispatch(array $m): void
    {
        $type = (string)$m['type'];
        $data = !empty($m['binary']) ? (string)base64_decode((string)$m['data']) : (string)($m['data'] ?? '');
        switch ($type) {
            case 'message':
                if ($this->messageHandler !== null) {
                    ($this->messageHandler)($data);
                } elseif ($this->server !== null) {
                    $this->server->send($data, !empty($m['binary']));
                }
                break;
            case 'close':
                if ($this->closeHandler !== null) {
                    ($this->closeHandler)($m['code'] ?? null, $m['reason'] ?? null);
                } elseif ($this->server !== null) {
                    $this->server->close(['code' => $m['code'] ?? 1000, 'reason' => $m['reason'] ?? '']);
                }
                $this->command(['type' => 'close', 'code' => (int)($m['code'] ?? 1000), 'reason' => (string)($m['reason'] ?? '')]);
                break;
            case 'server-message':
                $srv = $this->server;
                if ($srv !== null && $srv->messageHandler !== null) {
                    ($srv->messageHandler)($data);
                } else {
                    $this->send($data, !empty($m['binary']));
                }
                break;
            case 'server-close':
                $srv = $this->server;
                if ($srv !== null && $srv->closeHandler !== null) {
                    ($srv->closeHandler)($m['code'] ?? null, $m['reason'] ?? null);
                } else {
                    $this->close(['code' => $m['code'] ?? 1000, 'reason' => $m['reason'] ?? '']);
                }
                break;
        }
    }

    /** @internal JavaScript installed in pages when WebSocket routes exist. */
    public const SCRIPT = <<<'JS'
(() => {
  if (window.__pwliteWS || !window.WebSocket || !window.__pwliteWsBridge) return;
  const Native = window.WebSocket;
  const bridge = m => { try { window.__pwliteWsBridge(m); } catch (e) {} };
  const socks = new Map(); let seq = 0;
  const toB64 = buf => { let s = ''; const b = new Uint8Array(buf); for (let i = 0; i < b.length; i++) s += String.fromCharCode(b[i]); return btoa(s); };
  const fromB64 = s => { const bin = atob(s); const b = new Uint8Array(bin.length); for (let i = 0; i < bin.length; i++) b[i] = bin.charCodeAt(i); return b.buffer; };
  const enc = async d => {
    if (typeof d === 'string') return { data: d, binary: false };
    if (d instanceof Blob) return { data: toB64(await d.arrayBuffer()), binary: true };
    if (d instanceof ArrayBuffer) return { data: toB64(d), binary: true };
    if (ArrayBuffer.isView(d)) return { data: toB64(d.buffer.slice(d.byteOffset, d.byteOffset + d.byteLength)), binary: true };
    return { data: String(d), binary: false };
  };
  class MockWebSocket extends EventTarget {
    constructor(url, protocols) {
      super();
      const u = new URL(url, location.href); if (u.protocol === 'http:') u.protocol = 'ws:'; if (u.protocol === 'https:') u.protocol = 'wss:';
      this.url = u.href; this.readyState = 0; this.protocol = ''; this.extensions = ''; this.binaryType = 'blob'; this.bufferedAmount = 0;
      this.onopen = this.onmessage = this.onclose = this.onerror = null;
      this._id = ++seq; this._protocols = protocols; this._native = null; this._ip = false; this._is = false;
      socks.set(this._id, this);
      bridge({ id: this._id, type: 'create', url: this.url });
    }
    send(data) {
      if (this.readyState === 0) throw new DOMException("Failed to execute 'send' on 'WebSocket': Still in CONNECTING state.", 'InvalidStateError');
      if (this.readyState !== 1) return;
      if (this._ip || !this._native) enc(data).then(m => bridge({ id: this._id, type: 'message', ...m }));
      else this._native.send(data);
    }
    close(code, reason) {
      if (this.readyState >= 2) return;
      this.readyState = 2;
      if (this._native && !this._ip) this._native.close(code, reason);
      else bridge({ id: this._id, type: 'close', code: code ?? 1000, reason: reason ?? '' });
    }
    _emit(type, init) {
      const ev = type === 'message' ? new MessageEvent('message', init) : type === 'close' ? new CloseEvent('close', init) : new Event(type);
      this.dispatchEvent(ev);
      const h = this['on' + type]; if (typeof h === 'function') h.call(this, ev);
    }
    _open() { if (this.readyState !== 0) return; this.readyState = 1; this._emit('open'); }
    _deliver(data, binary) {
      if (binary) { const buf = typeof data === 'string' ? fromB64(data) : data; data = this.binaryType === 'arraybuffer' ? buf : new Blob([buf]); }
      this._emit('message', { data, origin: new URL(this.url).origin });
    }
    _finish(code, reason) { if (this.readyState === 3) return; this.readyState = 3; this._emit('close', { code, reason, wasClean: true }); socks.delete(this._id); }
    _connect() {
      const n = this._protocols === undefined ? new Native(this.url) : new Native(this.url, this._protocols);
      n.binaryType = 'arraybuffer'; this._native = n;
      n.onopen = () => { this.protocol = n.protocol; this.extensions = n.extensions; this._open(); };
      n.onmessage = e => {
        if (this._is) enc(e.data).then(m => bridge({ id: this._id, type: 'server-message', ...m }));
        else this._deliver(e.data, typeof e.data !== 'string');
      };
      n.onclose = e => { if (this._is) bridge({ id: this._id, type: 'server-close', code: e.code, reason: e.reason }); else this._finish(e.code, e.reason); };
      n.onerror = () => this._emit('error');
    }
  }
  for (const [k, v] of Object.entries({ CONNECTING: 0, OPEN: 1, CLOSING: 2, CLOSED: 3 })) {
    Object.defineProperty(MockWebSocket, k, { value: v }); Object.defineProperty(MockWebSocket.prototype, k, { value: v });
  }
  Object.defineProperty(window, '__pwliteWS', { value: {
    toPage(id, c) {
      const s = socks.get(id); if (!s) return;
      switch (c.type) {
        case 'passthrough': s._connect(); break;
        case 'routed': s._ip = c.interceptPage; s._is = c.interceptServer; if (c.connect) s._connect(); else s._open(); break;
        case 'connect': if (!s._native) s._connect(); break;
        case 'intercept': if (c.page) s._ip = true; if (c.server) s._is = true; break;
        case 'message': s._deliver(c.data, c.binary); break;
        case 'close': if (s._native && s._native.readyState < 2) s._native.close(c.code, c.reason); s._finish(c.code, c.reason); break;
        case 'server-send': if (s._native && s._native.readyState === 1) s._native.send(c.binary ? fromB64(c.data) : c.data); break;
        case 'server-close': if (s._native) s._native.close(c.code, c.reason); break;
      }
    }
  } });
  window.WebSocket = MockWebSocket;
})()
JS;
}

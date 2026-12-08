<?php
namespace NativePlaywright;

/** JS and CSS coverage of a page ($page->coverage()), in the same format as Playwright (Chromium only). */
final class Coverage
{
    /** @var array<string, string> scriptId => url */
    private array $scripts = [];
    /** @var array<string, string> styleSheetId => url */
    private array $sheets = [];
    private bool $jsOn = false;
    private bool $cssOn = false;
    private bool $jsReset = true;
    private bool $cssReset = true;
    private bool $jsAnonymous = false;
    private int $listener = 0;

    public function __construct(private Page $page)
    {
    }

    private function listen(): void
    {
        if ($this->listener !== 0) {
            return;
        }
        $self = $this;
        $this->listener = $this->page->transportForEvents()->on($this->page->sessionId, static function (string $m, array $p) use ($self): void {
            $self->onEvent($m, $p);
        });
    }

    /** @internal */
    public function onEvent(string $m, array $p): void
    {
        if ($m === 'Debugger.scriptParsed' && $this->jsOn) {
            $url = (string)($p['url'] ?? '');
            if ($url !== '' || $this->jsAnonymous) {
                $this->scripts[(string)$p['scriptId']] = $url;
            }
        } elseif ($m === 'CSS.styleSheetAdded' && $this->cssOn) {
            $h = (array)$p['header'];
            $this->sheets[(string)$h['styleSheetId']] = (string)($h['sourceURL'] ?? '');
        } elseif ($m === 'Page.frameNavigated' && empty($p['frame']['parentId'])) {
            if ($this->jsOn && $this->jsReset) {
                $this->scripts = [];
            }
            if ($this->cssOn && $this->cssReset) {
                $this->sheets = [];
            }
        }
    }

    /** options: resetOnNavigation (default true), reportAnonymousScripts (default false) */
    public function startJSCoverage(array $options = []): void
    {
        if ($this->jsOn) {
            throw new Exception('JSCoverage is already enabled');
        }
        $this->jsOn = true;
        $this->jsReset = (bool)($options['resetOnNavigation'] ?? true);
        $this->jsAnonymous = (bool)($options['reportAnonymousScripts'] ?? false);
        $this->scripts = [];
        $this->listen();
        $this->page->sendMany([
            ['Profiler.enable'],
            ['Profiler.startPreciseCoverage', ['callCount' => true, 'detailed' => true]],
            ['Debugger.enable'],
            ['Debugger.setSkipAllPauses', ['skip' => true]],
        ]);
    }

    /** @return list<array{url:string, scriptId:string, source:string, functions:list<array>}> */
    public function stopJSCoverage(): array
    {
        if (!$this->jsOn) {
            throw new Exception('JSCoverage is not enabled');
        }
        $r = $this->page->send('Profiler.takePreciseCoverage');
        $out = [];
        foreach ((array)($r['result'] ?? []) as $e) {
            $id = (string)$e['scriptId'];
            if (!array_key_exists($id, $this->scripts)) {
                continue;
            }
            try {
                $src = (string)($this->page->send('Debugger.getScriptSource', ['scriptId' => $id])['scriptSource'] ?? '');
            } catch (Exception $ex) {
                continue;
            }
            $out[] = ['url' => $this->scripts[$id], 'scriptId' => $id, 'source' => $src, 'functions' => (array)$e['functions']];
        }
        $this->page->sendMany([['Profiler.stopPreciseCoverage'], ['Profiler.disable'], ['Debugger.disable']]);
        $this->jsOn = false;
        $this->scripts = [];
        return $out;
    }

    /** options: resetOnNavigation (default true) */
    public function startCSSCoverage(array $options = []): void
    {
        if ($this->cssOn) {
            throw new Exception('CSSCoverage is already enabled');
        }
        $this->cssOn = true;
        $this->cssReset = (bool)($options['resetOnNavigation'] ?? true);
        $this->sheets = [];
        $this->listen();
        $this->page->sendMany([['DOM.enable'], ['CSS.enable'], ['CSS.startRuleUsageTracking']]);
    }

    /** @return list<array{url:string, text:string, ranges:list<array{start:int,end:int}>}> */
    public function stopCSSCoverage(): array
    {
        if (!$this->cssOn) {
            throw new Exception('CSSCoverage is not enabled');
        }
        $usage = (array)($this->page->send('CSS.stopRuleUsageTracking')['ruleUsage'] ?? []);
        $bySheet = [];
        foreach ($usage as $u) {
            if (!empty($u['used'])) {
                $bySheet[(string)$u['styleSheetId']][] = [(int)$u['startOffset'], (int)$u['endOffset']];
            }
        }
        $out = [];
        foreach ($this->sheets as $id => $url) {
            try {
                $text = (string)($this->page->send('CSS.getStyleSheetText', ['styleSheetId' => $id])['text'] ?? '');
            } catch (Exception $e) {
                continue;
            }
            $ranges = $bySheet[$id] ?? [];
            usort($ranges, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
            $merged = [];
            foreach ($ranges as [$s, $e]) {
                $n = count($merged);
                if ($n > 0 && $s <= $merged[$n - 1]['end']) {
                    $merged[$n - 1]['end'] = max($merged[$n - 1]['end'], $e);
                } else {
                    $merged[] = ['start' => $s, 'end' => $e];
                }
            }
            $out[] = ['url' => $url, 'text' => $text, 'ranges' => $merged];
        }
        $this->page->sendMany([['CSS.disable'], ['DOM.disable']]);
        $this->cssOn = false;
        $this->sheets = [];
        return $out;
    }
}

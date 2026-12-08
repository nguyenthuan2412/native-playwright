<?php
namespace NativePlaywright;

/** $page->accessibility()->snapshot(): the accessibility tree as Playwright returns it (deprecated in Playwright; prefer ariaSnapshot). */
final class Accessibility
{
    private const CONTROLS = ['button', 'checkbox', 'combobox', 'gridcell', 'link', 'listbox', 'menuitem', 'menuitemcheckbox',
        'menuitemradio', 'option', 'radio', 'scrollbar', 'searchbox', 'slider', 'spinbutton', 'switch', 'tab', 'textbox', 'treeitem'];
    private const BOOL_PROPS = ['disabled', 'expanded', 'focused', 'modal', 'multiline', 'multiselectable', 'readonly', 'required', 'selected'];

    public function __construct(private Page $page)
    {
    }

    /** options: interestingOnly (default true), root (ElementHandle) */
    public function snapshot(array $options = []): ?array
    {
        $nodes = (array)($this->page->send('Accessibility.getFullAXTree')['nodes'] ?? []);
        if ($nodes === []) {
            return null;
        }
        $byId = [];
        foreach ($nodes as $n) {
            $byId[(string)$n['nodeId']] = $n;
        }
        $root = $nodes[0];
        if (isset($options['root']) && $options['root'] instanceof ElementHandle) {
            $h = $options['root'];
            $node = (array)($h->frame()->send('DOM.describeNode', ['objectId' => $h->objectId()])['node'] ?? []);
            $found = null;
            foreach ($nodes as $n) {
                if ((int)($n['backendDOMNodeId'] ?? 0) === (int)($node['backendNodeId'] ?? -1)) {
                    $found = $n;
                    break;
                }
            }
            if ($found === null) {
                return null;
            }
            $root = $found;
        }
        $interestingOnly = (bool)($options['interestingOnly'] ?? true);
        $res = $this->build($root, $byId, $interestingOnly, true);
        return $res[0] ?? null;
    }

    private static function prop(array $n, string $name): mixed
    {
        foreach ((array)($n['properties'] ?? []) as $p) {
            if ($p['name'] === $name) {
                return $p['value']['value'] ?? null;
            }
        }
        return null;
    }

    private function interesting(array $n, string $role, string $name, bool $hasChildren): bool
    {
        if (!empty($n['ignored'])) {
            return false;
        }
        if (self::prop($n, 'focusable') || self::prop($n, 'editable') === 'richtext') {
            return true;
        }
        if (in_array($role, self::CONTROLS, true)) {
            return true;
        }
        return !$hasChildren && $name !== '';
    }

    /** Playwright's leaf heuristic: such nodes are reported without children. */
    private static function isLeaf(array $n, string $role, string $name): bool
    {
        if (empty($n['childIds'])) {
            return true;
        }
        if (in_array($role, ['textbox', 'searchbox'], true) || self::prop($n, 'editable') === 'plaintext') {
            return true;
        }
        if (self::prop($n, 'focusable') && $name !== '') {
            return true;
        }
        return $role === 'heading' && $name !== '';
    }

    /** @return list<array> serialized node(s): uninteresting nodes are replaced by their children */
    private function build(array $n, array $byId, bool $interestingOnly, bool $isRoot): array
    {
        $rawRole = (string)($n['role']['value'] ?? '');
        $leaf = !$isRoot && self::isLeaf($n, $rawRole, (string)($n['name']['value'] ?? ''));
        $children = [];
        foreach ($leaf ? [] : (array)($n['childIds'] ?? []) as $cid) {
            if (isset($byId[(string)$cid])) {
                foreach ($this->build($byId[(string)$cid], $byId, $interestingOnly, false) as $c) {
                    $children[] = $c;
                }
            }
        }
        $role = $rawRole;
        $role = match ($role) {
            'RootWebArea' => 'WebArea',
            'StaticText' => 'text',
            default => $role,
        };
        $name = (string)($n['name']['value'] ?? '');
        if (!empty($n['ignored']) || ($interestingOnly && !$isRoot && !$this->interesting($n, $role, $name, !$leaf && $children !== []))) {
            return $children;
        }
        $out = ['role' => $role, 'name' => $name];
        foreach (['value' => 'value', 'description' => 'description'] as $k => $src) {
            $v = $n[$src]['value'] ?? null;
            if ($v !== null && $v !== '') {
                $out[$k] = $v;
            }
        }
        foreach (['keyshortcuts', 'roledescription', 'valuetext', 'autocomplete', 'haspopup', 'invalid', 'orientation'] as $p) {
            $v = self::prop($n, $p);
            if ($v !== null && $v !== '' && $v !== 'false') {
                $out[$p] = $v;
            }
        }
        foreach (self::BOOL_PROPS as $p) {
            if (self::prop($n, $p) === true) {
                $out[$p] = true;
            }
        }
        foreach (['checked', 'pressed'] as $p) {
            $v = self::prop($n, $p);
            if ($v === 'mixed') {
                $out[$p] = 'mixed';
            } elseif ($v === 'true' || $v === true) {
                $out[$p] = true;
            } elseif ($v === 'false' && in_array($role, ['checkbox', 'radio', 'switch', 'menuitemcheckbox', 'button'], true)) {
                $out[$p] = false;
            }
        }
        foreach (['level', 'valuemin', 'valuemax'] as $p) {
            $v = self::prop($n, $p);
            if (is_numeric($v)) {
                $out[$p] = $v + 0;
            }
        }
        if ($children !== []) {
            $out['children'] = $children;
        }
        return [$out];
    }
}

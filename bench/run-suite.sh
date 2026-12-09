#!/bin/sh
# Runs bench/suite.php (Native Playwright) and bench/suite.mjs (Playwright for Node) and prints a Markdown table.
#   NATIVE_PLAYWRIGHT_CHROME=/path/chrome-headless-shell EXT=/path/native_playwright.so bench/run-suite.sh
# Needs: npm i --prefix bench @playwright/test
set -u
cd "$(dirname "$0")/.."
EXT=${EXT:-$PWD/ext/modules/native_playwright.so}
PHP=${PHP:-php}
OUT=${OUT:-$(mktemp -d)}
mkdir -p "$OUT"
$PHP -S 127.0.0.1:8011 -t tests/www >/dev/null 2>&1 &
WWW=$!
trap 'kill $WWW 2>/dev/null' EXIT
sleep 0.5
export BASE=http://127.0.0.1:8011
echo "== Native Playwright" >&2
$PHP -d extension="$EXT" bench/suite.php > "$OUT/php.tsv"
echo "== Playwright (Node)" >&2
node bench/suite.mjs > "$OUT/node.tsv"
$PHP -r '
$read = function ($f) { $r = []; foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) { [$k, $v] = explode("\t", $l); $r[$k] = (float)$v; } return $r; };
$a = $read($argv[1]); $b = $read($argv[2]);
$fmt = fn($v) => $v === null ? "n/a" : ($v < 1 ? sprintf("%.3f", $v) : ($v < 100 ? sprintf("%.2f", $v) : sprintf("%.0f", $v)));
echo "| Scenario | Native Playwright (ms) | Playwright Node (ms) | Ratio |\n|---|---:|---:|---:|\n";
$faster = 0; $n = 0;
foreach ($a as $k => $v) {
    $w = $b[$k] ?? null; $ratio = $w ? $w / $v : null;
    if ($ratio) { $n++; if ($ratio >= 1) $faster++; }
    printf("| %s | %s | %s | %s |\n", $k, $fmt($v), $fmt($w), $ratio === null ? "" : ($ratio >= 1 ? sprintf("**%.2f× faster**", $ratio) : sprintf("%.2f× slower", 1 / $ratio)));
}
fprintf(STDERR, "\nNative Playwright faster or equal in %d of %d scenarios\n", $faster, $n);
' "$OUT/php.tsv" "$OUT/node.tsv"

#!/bin/sh
# Opens a trace recorded by Native Playwright in Playwright's own Trace Viewer (needs Node.js).
set -e
cd "$(dirname "$0")/.."
EXT=${EXT:-$PWD/ext/modules/native_playwright.so}
TRACE=$(mktemp -d)/trace.zip
php -S 127.0.0.1:8001 -t tests/www >/dev/null 2>&1 &
S1=$!
sleep 0.5
php -d extension=$EXT tests/trace-viewer.php 9500 "$TRACE" record
npx --yes playwright@latest show-trace --host 127.0.0.1 --port 9500 "$TRACE" >/dev/null 2>&1 &
V=$!
for i in $(seq 1 60); do curl -fs http://127.0.0.1:9500/ >/dev/null 2>&1 && break; sleep 1; done
rc=0
php -d extension=$EXT tests/trace-viewer.php 9500 "$TRACE" check || rc=1
kill $S1 $V 2>/dev/null || true
exit $rc

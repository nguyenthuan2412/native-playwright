#!/bin/sh
# Runs the e2e suite in both modes against two local origins.
cd "$(dirname "$0")/.."
PHP_CLI_SERVER_WORKERS=6 php -S 127.0.0.1:8001 -t tests/www >/dev/null 2>&1 &
S1=$!
php -S 127.0.0.1:8002 -t tests/www >/dev/null 2>&1 &
S2=$!
php tests/ws-server.php 127.0.0.1:8003 >/dev/null 2>&1 &
S3=$!
sleep 0.5
rc=0
EXT=${EXT:-$PWD/ext/modules/native_playwright.so}
export EXT
php -d extension=$EXT tests/e2e.php || rc=1
if php -m | grep -qi '^swoole$'; then
  php -d extension=$EXT tests/e2e.php swoole || rc=1
else
  echo "== Swoole not installed: skipping coroutine mode"
fi
kill $S1 $S2 $S3
exit $rc

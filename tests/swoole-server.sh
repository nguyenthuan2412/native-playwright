#!/bin/sh
# Smoke test for examples/swoole-server.php: concurrent screenshot requests must all return PNGs.
#   EXT=/path/native_playwright.so tests/swoole-server.sh
set -u
cd "$(dirname "$0")/.."
EXT=${EXT:-$PWD/ext/modules/native_playwright.so}
php -S 127.0.0.1:8011 -t tests/www >/dev/null 2>&1 &
WWW=$!
PORT=9511 php -d extension="$EXT" examples/swoole-server.php > /tmp/np-swoole-server.log 2>&1 &
SRV=$!
trap 'kill $SRV $WWW 2>/dev/null' EXIT
up=0
for _ in $(seq 1 50); do
  curl -s -o /dev/null "http://127.0.0.1:9511/?url=http://127.0.0.1:8011/index.html" && { up=1; break; }
  sleep 0.2
done
[ $up -eq 1 ] || { echo "FAIL server did not start"; cat /tmp/np-swoole-server.log; exit 1; }
D=$(mktemp -d)
for i in 1 2 3 4 5 6 7 8; do
  curl -s -o "$D/$i.png" -w "%{http_code}\n" "http://127.0.0.1:9511/?url=http://127.0.0.1:8011/index.html" > "$D/$i.code" &
done
wait_curls() { for j in 1 2 3 4 5 6 7 8; do while [ ! -s "$D/$j.code" ]; do sleep 0.1; done; done; }
wait_curls
rc=0
for i in 1 2 3 4 5 6 7 8; do
  code=$(cat "$D/$i.code")
  magic=$(head -c 4 "$D/$i.png" | od -An -c | tr -d ' ')
  if [ "$code" = "200" ] && [ "$magic" = "211PNG" ]; then :; else echo "FAIL request $i: HTTP $code"; head -c 300 "$D/$i.png"; echo; rc=1; fi
done
[ $rc -eq 0 ] && echo "PASS swoole-server example: 8 concurrent screenshots"
exit $rc

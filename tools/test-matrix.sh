#!/bin/sh
# Build ext/ with phpize and run the e2e suite (blocking + Swoole) in each PHP image.
#   tools/test-matrix.sh 8.1-cli 8.1-zts 8.2-cli ...
cd "$(dirname "$0")/.."
for tag in "$@"; do
  docker build -q -f Dockerfile.test --build-arg PHP_TAG=$tag -t np-test:$tag . >/dev/null 2>/tmp/np-img-$tag.err || { echo "$tag: IMAGE BUILD FAILED"; tail -3 /tmp/np-img-$tag.err; continue; }
  docker run --rm -v "$PWD":/src:ro np-test:$tag sh -c '
    B=$(mktemp -d); cp -R /src/ext/. $B; cd $B
    phpize >/dev/null 2>&1 && ./configure >/dev/null 2>&1 && make -j4 >make.log 2>&1 || { echo "BUILD FAILED"; grep -m5 "error" make.log; exit 1; }
    W=$(mktemp -d); cp -R /src/tests $W/; cd $W
    PHP_CLI_SERVER_WORKERS=6 php -S 127.0.0.1:8001 -t tests/www >/dev/null 2>&1 & php -S 127.0.0.1:8002 -t tests/www >/dev/null 2>&1 &
    php tests/ws-server.php 127.0.0.1:8003 >/dev/null 2>&1 & sleep 1
    export EXT=$B/modules/native_playwright.so
    X="php -d extension=$B/modules/native_playwright.so"
    $X tests/e2e.php > b.txt 2>&1; rb=$?
    sw="no-swoole"; rs=0
    if php -m | grep -qi swoole; then $X tests/e2e.php swoole > s.txt 2>&1; rs=$?; sw="swoole $(php -r "echo SWOOLE_VERSION;") exit=$rs $(grep -E "[0-9]+ passed" s.txt)"; fi
    echo "PHP $(php -r "echo PHP_VERSION, PHP_ZTS ? \" ZTS\" : \" NTS\";") | blocking exit=$rb $(grep -E "[0-9]+ passed" b.txt) | $sw"
    [ $rb -ne 0 ] && grep -E "FAIL|Fatal|Segm" b.txt | head -5
    [ $rs -ne 0 ] && grep -E "FAIL|Fatal|Segm" s.txt | head -5; true' 2>&1 | sed "s/^/$tag: /"
done

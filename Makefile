# Build and test helpers (tests run in official php Docker images, see Dockerfile.test).
TAGS_NTS = 8.1-cli 8.2-cli 8.3-cli 8.4-cli 8.5-cli 8.6-cli
TAGS_ZTS = 8.1-zts 8.2-zts 8.3-zts 8.4-zts 8.5-zts 8.6-zts
TAG     ?= 8.5-cli
VERSION  = $(shell sed -n 's/^\#define PHP_NATIVE_PLAYWRIGHT_VERSION "\(.*\)"/\1/p' ext/php_native_playwright.h)

.PHONY: library package test matrix shell

library:          ## embed src/NativePlaywright/*.php into ext/library.h, regenerate stubs/
	php tools/gen-library.php
	php tools/gen-stubs.php

package: library  ## regenerate ext/package.xml (PECL)
	php tools/package-xml.php ext $(VERSION)

test: library     ## build + e2e (blocking + Swoole) on one image: make test TAG=8.1-zts
	tools/test-matrix.sh $(TAG)

matrix: library   ## build + e2e on PHP 8.1-8.6, NTS and ZTS
	tools/test-matrix.sh $(TAGS_NTS) $(TAGS_ZTS)

shell:
	docker build -q -f Dockerfile.test --build-arg PHP_TAG=$(TAG) -t np-test:$(TAG) . >/dev/null
	docker run --rm -it -v "$(CURDIR)":/work np-test:$(TAG) bash

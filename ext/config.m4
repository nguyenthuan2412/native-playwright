dnl native_playwright: Playwright-style browser automation for PHP (CDP over pipe), no Node.js.

PHP_ARG_ENABLE([native-playwright],
  [whether to enable native_playwright support],
  [AS_HELP_STRING([--disable-native-playwright], [Disable native_playwright support])],
  [yes])

if test "$PHP_NATIVE_PLAYWRIGHT" != "no"; then
  PHP_NEW_EXTENSION(native_playwright, native_playwright.c pipe.c, $ext_shared,, -DZEND_ENABLE_STATIC_TSRMLS_CACHE=1)
  PHP_ADD_EXTENSION_DEP(native_playwright, json)
  PHP_ADD_EXTENSION_DEP(native_playwright, spl)
fi

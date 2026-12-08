#ifndef PHP_NATIVE_PLAYWRIGHT_H
#define PHP_NATIVE_PLAYWRIGHT_H

extern zend_module_entry native_playwright_module_entry;
#define phpext_native_playwright_ptr &native_playwright_module_entry

#define PHP_NATIVE_PLAYWRIGHT_VERSION "0.2.0"

ZEND_BEGIN_MODULE_GLOBALS(native_playwright)
    bool enable_library;
    char *library_path;
ZEND_END_MODULE_GLOBALS(native_playwright)

ZEND_EXTERN_MODULE_GLOBALS(native_playwright)
#define NP_G(v) ZEND_MODULE_GLOBALS_ACCESSOR(native_playwright, v)

#if defined(ZTS) && defined(COMPILE_DL_NATIVE_PLAYWRIGHT)
ZEND_TSRMLS_CACHE_EXTERN()
#endif

/* pipe.c */
void np_pipe_minit(void);

/* NativePlaywright\Exception if the library is loadable, \RuntimeException otherwise */
zend_class_entry *np_exception_ce(void);

#endif

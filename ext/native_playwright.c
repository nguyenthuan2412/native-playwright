/*
 * native_playwright - Playwright-style browser automation for PHP, without Node.js.
 *
 * Two halves, like Swoole's "library":
 *   - native code (pipe.c): spawn Chromium, CDP pipe I/O, frame splitting
 *   - the Playwright API written in PHP (the src/NativePlaywright directory), embedded in
 *     this .so (library.h) and compiled lazily by an autoloader on first use.
 *
 * ini:
 *   native_playwright.enable_library = 1     load the embedded PHP library
 *   native_playwright.library_path   = ""    load the PHP library from this directory instead
 *                                            (development: edit PHP without rebuilding)
 */
#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "php.h"
#include "php_ini.h"
#include "ext/standard/info.h"
#include "zend_exceptions.h"
#include "php_native_playwright.h"

#include "library.h"

ZEND_DECLARE_MODULE_GLOBALS(native_playwright)

#define NP_NS "NativePlaywright\\"
#define NP_NS_LEN (sizeof(NP_NS) - 1)
#define NP_AUTOLOAD_FN "NativePlaywright\\Native\\autoload"

static const char np_prelude[] = "declare(strict_types=1);\n";

PHP_INI_BEGIN()
    STD_PHP_INI_BOOLEAN("native_playwright.enable_library", "1", PHP_INI_SYSTEM | PHP_INI_PERDIR, OnUpdateBool,
                        enable_library, zend_native_playwright_globals, native_playwright_globals)
    STD_PHP_INI_ENTRY("native_playwright.library_path", "", PHP_INI_ALL, OnUpdateString,
                      library_path, zend_native_playwright_globals, native_playwright_globals)
PHP_INI_END()

zend_class_entry *np_exception_ce(void)
{
    zend_string *name = zend_string_init(ZEND_STRL(NP_NS "Exception"), 0);
    zend_class_entry *ce = zend_lookup_class(name);
    zend_string_release(name);
    return ce ? ce : zend_ce_exception;
}

/* Compile one library file. src must not contain the opening "<?php" tag. */
static void np_eval(const char *src, size_t len, const char *filename)
{
    size_t total = sizeof(np_prelude) - 1 + len;
    char *code = emalloc(total + 1);
    memcpy(code, np_prelude, sizeof(np_prelude) - 1);
    memcpy(code + sizeof(np_prelude) - 1, src, len);
    code[total] = '\0';
    zend_eval_stringl(code, total, NULL, (char *) filename);
    efree(code);
}

static void np_load_from_path(const char *dir, const char *short_name)
{
    char path[MAXPATHLEN];
    snprintf(path, sizeof(path), "%s/%s.php", dir, short_name);
    php_stream *s = php_stream_open_wrapper(path, "rb", 0, NULL);
    if (!s) {
        return;
    }
    zend_string *content = php_stream_copy_to_mem(s, PHP_STREAM_COPY_ALL, 0);
    php_stream_close(s);
    if (!content) {
        return;
    }
    const char *p = ZSTR_VAL(content);
    size_t len = ZSTR_LEN(content);
    if (len >= 5 && strncmp(p, "<?php", 5) == 0) {
        p += 5;
        len -= 5;
    }
    np_eval(p, len, path);
    zend_string_release(content);
}

/* {{{ NativePlaywright\Native\autoload(string $class): void */
PHP_FUNCTION(np_autoload)
{
    zend_string *cls;
    ZEND_PARSE_PARAMETERS_START(1, 1)
        Z_PARAM_STR(cls)
    ZEND_PARSE_PARAMETERS_END();

    if (ZSTR_LEN(cls) <= NP_NS_LEN || strncasecmp(ZSTR_VAL(cls), NP_NS, NP_NS_LEN) != 0) {
        return;
    }
    const char *short_name = ZSTR_VAL(cls) + NP_NS_LEN;
    if (strchr(short_name, '\\') != NULL) {
        return; /* NativePlaywright\Native\* are internal classes */
    }
    if (NP_G(library_path) && NP_G(library_path)[0] != '\0') {
        np_load_from_path(NP_G(library_path), short_name);
        return;
    }
    for (size_t i = 0; i < sizeof(np_library) / sizeof(np_library[0]); i++) {
        if (strcasecmp(np_library[i].name, short_name) == 0) {
            char filename[128];
            snprintf(filename, sizeof(filename), "native_playwright://%s.php", np_library[i].name);
            np_eval(np_library[i].source, np_library[i].length, filename);
            return;
        }
    }
}
/* }}} */

/* {{{ NativePlaywright\expect(mixed $actual, string $message = ''): object
 * Functions can't be autoloaded, so this lives in C and forwards to the PHP library. */
PHP_FUNCTION(np_expect)
{
    zval *actual;
    zend_string *message = NULL;
    ZEND_PARSE_PARAMETERS_START(1, 2)
        Z_PARAM_ZVAL(actual)
        Z_PARAM_OPTIONAL
        Z_PARAM_STR(message)
    ZEND_PARSE_PARAMETERS_END();

    zval fn, args[2];
    ZVAL_STRING(&fn, "NativePlaywright\\Expect::that");
    ZVAL_COPY_VALUE(&args[0], actual);
    if (message) {
        ZVAL_STR(&args[1], message);
    } else {
        ZVAL_EMPTY_STRING(&args[1]);
    }
    call_user_function(NULL, NULL, &fn, return_value, 2, args);
    zval_ptr_dtor(&fn);
}
/* }}} */

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_np_autoload, 0, 1, IS_VOID, 0)
    ZEND_ARG_TYPE_INFO(0, class, IS_STRING, 0)
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_np_expect, 0, 1, IS_OBJECT, 0)
    ZEND_ARG_TYPE_INFO(0, actual, IS_MIXED, 0)
    ZEND_ARG_TYPE_INFO_WITH_DEFAULT_VALUE(0, message, IS_STRING, 0, "\"\"")
ZEND_END_ARG_INFO()

static const zend_function_entry np_functions[] = {
    ZEND_NS_NAMED_FE("NativePlaywright\\Native", autoload, ZEND_FN(np_autoload), arginfo_np_autoload)
    ZEND_NS_NAMED_FE("NativePlaywright", expect, ZEND_FN(np_expect), arginfo_np_expect)
    PHP_FE_END
};

static PHP_GINIT_FUNCTION(native_playwright)
{
#if defined(ZTS) && defined(COMPILE_DL_NATIVE_PLAYWRIGHT)
    ZEND_TSRMLS_CACHE_UPDATE();
#endif
    native_playwright_globals->enable_library = true;
    native_playwright_globals->library_path = NULL;
}

PHP_MINIT_FUNCTION(native_playwright)
{
    REGISTER_INI_ENTRIES();
    np_pipe_minit();
    return SUCCESS;
}

PHP_MSHUTDOWN_FUNCTION(native_playwright)
{
    UNREGISTER_INI_ENTRIES();
    return SUCCESS;
}

PHP_RINIT_FUNCTION(native_playwright)
{
#if defined(ZTS) && defined(COMPILE_DL_NATIVE_PLAYWRIGHT)
    ZEND_TSRMLS_CACHE_UPDATE();
#endif
    if (NP_G(enable_library)) {
        zval fn, arg, ret;
        ZVAL_STRING(&fn, "spl_autoload_register");
        ZVAL_STRING(&arg, NP_AUTOLOAD_FN);
        ZVAL_UNDEF(&ret);
        call_user_function(NULL, NULL, &fn, &ret, 1, &arg);
        zval_ptr_dtor(&ret);
        zval_ptr_dtor(&arg);
        zval_ptr_dtor(&fn);
    }
    return SUCCESS;
}

PHP_MINFO_FUNCTION(native_playwright)
{
    char classes[16];
    snprintf(classes, sizeof(classes), "%zu", sizeof(np_library) / sizeof(np_library[0]));
    php_info_print_table_start();
    php_info_print_table_header(2, "native_playwright support", "enabled");
    php_info_print_table_row(2, "Version", PHP_NATIVE_PLAYWRIGHT_VERSION);
    php_info_print_table_row(2, "Transport", "Chrome DevTools Protocol over --remote-debugging-pipe");
    php_info_print_table_row(2, "Embedded library classes", classes);
#ifdef ZTS
    php_info_print_table_row(2, "Thread safety", "enabled");
#else
    php_info_print_table_row(2, "Thread safety", "disabled");
#endif
    php_info_print_table_end();
    DISPLAY_INI_ENTRIES();
}

static const zend_module_dep np_deps[] = {
    ZEND_MOD_REQUIRED("json")
    ZEND_MOD_REQUIRED("spl")
    ZEND_MOD_END
};

zend_module_entry native_playwright_module_entry = {
    STANDARD_MODULE_HEADER_EX,
    NULL,
    np_deps,
    "native_playwright",
    np_functions,
    PHP_MINIT(native_playwright),
    PHP_MSHUTDOWN(native_playwright),
    PHP_RINIT(native_playwright),
    NULL,
    PHP_MINFO(native_playwright),
    PHP_NATIVE_PLAYWRIGHT_VERSION,
    PHP_MODULE_GLOBALS(native_playwright),
    PHP_GINIT(native_playwright),
    NULL,
    NULL,
    STANDARD_MODULE_PROPERTIES_EX
};

#ifdef COMPILE_DL_NATIVE_PLAYWRIGHT
#ifdef ZTS
ZEND_TSRMLS_CACHE_DEFINE()
#endif
ZEND_GET_MODULE(native_playwright)
#endif

/*
 * NativePlaywright\Native\Pipe - the only part that needs native code.
 *
 * Spawns Chromium with --remote-debugging-pipe (fd 3 = commands in, fd 4 =
 * messages out) and exchanges '\0'-delimited CDP frames on non-blocking fds.
 * JSON, routing, Swoole integration and the Playwright API live in the PHP
 * library embedded in this extension (see library.h).
 */
#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "php.h"
#include "zend_exceptions.h"
#include "zend_interfaces.h"
#include "php_native_playwright.h"

#include <errno.h>
#include <stddef.h>
#include <fcntl.h>
#include <ftw.h>
#include <limits.h>
#include <poll.h>
#include <signal.h>
#include <spawn.h>
#include <stdlib.h>
#include <string.h>
#include <sys/time.h>
#include <sys/wait.h>
#include <unistd.h>

#ifndef PATH_MAX
#define PATH_MAX 4096
#endif

extern char **environ;

#define NP_READ_CHUNK 65536

static zend_class_entry *np_pipe_ce;
static zend_object_handlers np_pipe_handlers;

typedef struct {
    pid_t pid;
    int rfd; /* we read  <- chrome fd 4 */
    int wfd; /* we write -> chrome fd 3 */
    char *buf;
    size_t len, cap;
    char *tmp_profile;
    bool eof;
    bool closed;
    zend_object std;
} np_pipe;

static inline np_pipe *np_pipe_from(zend_object *o)
{
    return (np_pipe *) ((char *) o - offsetof(np_pipe, std));
}
#define Z_NP_PIPE_P(zv) np_pipe_from(Z_OBJ_P(zv))

static double np_now(void)
{
    struct timeval tv;
    gettimeofday(&tv, NULL);
    return (double) tv.tv_sec + (double) tv.tv_usec / 1e6;
}

static int np_rm_cb(const char *p, const struct stat *sb, int flag, struct FTW *ftw)
{
    (void) sb; (void) flag; (void) ftw;
    return remove(p);
}

static void np_pipe_close(np_pipe *p, bool graceful)
{
    if (p->closed) {
        return;
    }
    p->closed = true;
    if (graceful && p->wfd >= 0) {
        static const char msg[] = "{\"id\":0,\"method\":\"Browser.close\"}"; /* sizeof includes '\0' */
        ssize_t w = write(p->wfd, msg, sizeof(msg));
        (void) w;
    }
    if (p->wfd >= 0) { close(p->wfd); p->wfd = -1; }
    if (p->rfd >= 0) { close(p->rfd); p->rfd = -1; }
    if (p->pid > 0) {
        int st;
        double deadline = np_now() + (graceful ? 3.0 : 0.0);
        for (;;) {
            pid_t r = waitpid(p->pid, &st, WNOHANG);
            if (r == p->pid || (r < 0 && errno != EINTR)) {
                break;
            }
            if (np_now() >= deadline) {
                kill(p->pid, SIGKILL);
                waitpid(p->pid, &st, 0);
                break;
            }
            usleep(10000);
        }
        p->pid = -1;
    }
    if (p->tmp_profile) {
        nftw(p->tmp_profile, np_rm_cb, 16, FTW_DEPTH | FTW_PHYS);
        free(p->tmp_profile);
        p->tmp_profile = NULL;
    }
    if (p->buf) {
        efree(p->buf);
        p->buf = NULL;
        p->len = p->cap = 0;
    }
}

static zend_object *np_pipe_create(zend_class_entry *ce)
{
    np_pipe *p = zend_object_alloc(sizeof(np_pipe), ce);
    p->pid = -1;
    p->rfd = p->wfd = -1;
    p->closed = true; /* until spawned */
    zend_object_std_init(&p->std, ce);
    object_properties_init(&p->std, ce);
    p->std.handlers = &np_pipe_handlers;
    return &p->std;
}

static void np_pipe_free(zend_object *o)
{
    np_pipe *p = np_pipe_from(o);
    np_pipe_close(p, true);
    zend_object_std_dtor(o);
}

static int np_dup_high(int fd)
{
    /* keep pipe ends above fd 4 so dup2(x, 3/4) in the child never clobbers them */
    int n = fcntl(fd, F_DUPFD, 10);
    if (n >= 0) {
        fcntl(n, F_SETFD, FD_CLOEXEC);
    }
    close(fd);
    return n;
}

static void np_set_nonblock(int fd)
{
    fcntl(fd, F_SETFL, fcntl(fd, F_GETFL) | O_NONBLOCK);
}

/* {{{ static Pipe::spawn(string $executable, array $args = [], string $userDataDir = '', ?array $env = null): static
 * $env: full environment for the browser as ['NAME' => 'value']; null inherits the current environment. */
PHP_METHOD(NativePlaywright_Native_Pipe, spawn)
{
    zend_string *exe, *udd = NULL;
    HashTable *args = NULL, *env = NULL;

    ZEND_PARSE_PARAMETERS_START(1, 4)
        Z_PARAM_STR(exe)
        Z_PARAM_OPTIONAL
        Z_PARAM_ARRAY_HT(args)
        Z_PARAM_STR(udd)
        Z_PARAM_ARRAY_HT_OR_NULL(env)
    ZEND_PARSE_PARAMETERS_END();

    char *tmp_profile = NULL;
    char udd_arg[PATH_MAX + 32];
    if (udd && ZSTR_LEN(udd) > 0) {
        snprintf(udd_arg, sizeof(udd_arg), "--user-data-dir=%s", ZSTR_VAL(udd));
    } else {
        const char *td = getenv("TMPDIR");
        char tmpl[PATH_MAX];
        snprintf(tmpl, sizeof(tmpl), "%s/native-playwright-XXXXXX", td && *td ? td : "/tmp");
        if (!mkdtemp(tmpl)) {
            zend_throw_exception_ex(np_exception_ce(), 0, "mkdtemp: %s", strerror(errno));
            RETURN_THROWS();
        }
        tmp_profile = strdup(tmpl);
        snprintf(udd_arg, sizeof(udd_arg), "--user-data-dir=%s", tmpl);
    }

    uint32_t nargs = args ? zend_hash_num_elements(args) : 0;
    char **argv = ecalloc(nargs + 4, sizeof(char *));
    zend_string **keep = ecalloc(nargs + 1, sizeof(zend_string *));
    int ai = 0, ki = 0;
    argv[ai++] = ZSTR_VAL(exe);
    argv[ai++] = "--remote-debugging-pipe";
    argv[ai++] = udd_arg;
    if (args) {
        zval *v;
        ZEND_HASH_FOREACH_VAL(args, v) {
            zend_string *s = zval_get_string(v);
            keep[ki++] = s;
            argv[ai++] = ZSTR_VAL(s);
        } ZEND_HASH_FOREACH_END();
    }
    argv[ai] = NULL;

    /* custom environment: "NAME=value" strings */
    char **envp = environ;
    zend_string **envkeep = NULL;
    uint32_t nenv = env ? zend_hash_num_elements(env) : 0;
    if (env) {
        envp = ecalloc(nenv + 1, sizeof(char *));
        envkeep = ecalloc(nenv + 1, sizeof(zend_string *));
        uint32_t ei = 0;
        zend_string *key;
        zval *v;
        ZEND_HASH_FOREACH_STR_KEY_VAL(env, key, v) {
            if (!key) {
                continue;
            }
            zend_string *val = zval_get_string(v);
            zend_string *kv = zend_string_concat3(ZSTR_VAL(key), ZSTR_LEN(key), "=", 1, ZSTR_VAL(val), ZSTR_LEN(val));
            zend_string_release(val);
            envkeep[ei] = kv;
            envp[ei++] = ZSTR_VAL(kv);
        } ZEND_HASH_FOREACH_END();
        envp[ei] = NULL;
        nenv = ei;
    }

    int in[2] = {-1, -1}, out[2] = {-1, -1};
    int err = 0;
    pid_t pid = -1;
    if (pipe(in) < 0 || pipe(out) < 0) {
        err = errno;
    } else {
        in[0] = np_dup_high(in[0]);
        in[1] = np_dup_high(in[1]);
        out[0] = np_dup_high(out[0]);
        out[1] = np_dup_high(out[1]);

        posix_spawn_file_actions_t fa;
        posix_spawnattr_t at;
        posix_spawn_file_actions_init(&fa);
        posix_spawnattr_init(&at);
        posix_spawn_file_actions_addopen(&fa, 0, "/dev/null", O_RDONLY, 0);
        posix_spawn_file_actions_addopen(&fa, 1, "/dev/null", O_WRONLY, 0);
        posix_spawn_file_actions_addopen(&fa, 2, "/dev/null", O_WRONLY, 0);
        posix_spawn_file_actions_adddup2(&fa, in[0], 3);
        posix_spawn_file_actions_adddup2(&fa, out[1], 4);
        short flags = POSIX_SPAWN_SETSIGMASK | POSIX_SPAWN_SETSIGDEF;
#ifdef POSIX_SPAWN_CLOEXEC_DEFAULT
        /* macOS: don't leak Swoole sockets / eventfds into Chromium */
        flags |= POSIX_SPAWN_CLOEXEC_DEFAULT;
        posix_spawn_file_actions_addinherit_np(&fa, 3);
        posix_spawn_file_actions_addinherit_np(&fa, 4);
#endif
        sigset_t none, all;
        sigemptyset(&none);
        sigfillset(&all);
        posix_spawnattr_setsigmask(&at, &none);
        posix_spawnattr_setsigdefault(&at, &all);
        posix_spawnattr_setflags(&at, flags);

        err = posix_spawn(&pid, argv[0], &fa, &at, argv, envp);
        posix_spawn_file_actions_destroy(&fa);
        posix_spawnattr_destroy(&at);
        close(in[0]);
        close(out[1]);
        if (err != 0) {
            close(in[1]);
            close(out[0]);
        }
    }

    for (int i = 0; i < ki; i++) {
        zend_string_release(keep[i]);
    }
    efree(keep);
    efree(argv);
    if (env) {
        for (uint32_t i = 0; i < nenv; i++) {
            zend_string_release(envkeep[i]);
        }
        efree(envkeep);
        efree(envp);
    }

    if (err != 0) {
        if (tmp_profile) {
            nftw(tmp_profile, np_rm_cb, 16, FTW_DEPTH | FTW_PHYS);
            free(tmp_profile);
        }
        zend_throw_exception_ex(np_exception_ce(), 0, "cannot start %s: %s", ZSTR_VAL(exe), strerror(err));
        RETURN_THROWS();
    }

    object_init_ex(return_value, np_pipe_ce);
    np_pipe *p = Z_NP_PIPE_P(return_value);
    p->pid = pid;
    p->wfd = in[1];
    p->rfd = out[0];
    p->tmp_profile = tmp_profile;
    p->closed = false;
    np_set_nonblock(p->rfd);
    np_set_nonblock(p->wfd);
}
/* }}} */

#define NP_PIPE_THIS(p) \
    np_pipe *p = Z_NP_PIPE_P(ZEND_THIS)

/* {{{ Pipe::write(string $json): bool   (the '\0' terminator is added here) */
PHP_METHOD(NativePlaywright_Native_Pipe, write)
{
    zend_string *json;
    ZEND_PARSE_PARAMETERS_START(1, 1)
        Z_PARAM_STR(json)
    ZEND_PARSE_PARAMETERS_END();
    NP_PIPE_THIS(p);
    if (p->closed || p->wfd < 0) {
        RETURN_FALSE;
    }
    const char *d = ZSTR_VAL(json);
    size_t n = ZSTR_LEN(json) + 1; /* zend_strings are NUL-terminated */
    while (n > 0) {
        ssize_t w = write(p->wfd, d, n);
        if (w > 0) {
            d += w;
            n -= (size_t) w;
            continue;
        }
        if (w < 0 && errno == EINTR) {
            continue;
        }
        if (w < 0 && (errno == EAGAIN || errno == EWOULDBLOCK)) {
            struct pollfd pfd = {p->wfd, POLLOUT, 0};
            poll(&pfd, 1, 1000);
            continue;
        }
        RETURN_FALSE;
    }
    RETURN_TRUE;
}
/* }}} */

/* {{{ Pipe::read(float $timeout = 0.0): ?array
 * Waits up to $timeout seconds, then returns every complete frame (list<string>).
 * Returns null once the browser closed the pipe and no frames are left. */
PHP_METHOD(NativePlaywright_Native_Pipe, read)
{
    double timeout = 0.0;
    ZEND_PARSE_PARAMETERS_START(0, 1)
        Z_PARAM_OPTIONAL
        Z_PARAM_DOUBLE(timeout)
    ZEND_PARSE_PARAMETERS_END();
    NP_PIPE_THIS(p);
    if (p->closed || p->rfd < 0) {
        RETURN_NULL();
    }
    if (timeout > 0 && !p->eof) {
        struct pollfd pfd = {p->rfd, POLLIN, 0};
        int r;
        do {
            r = poll(&pfd, 1, (int) (timeout * 1000));
        } while (r < 0 && errno == EINTR);
        if (r <= 0) {
            RETURN_EMPTY_ARRAY();
        }
    }
    while (!p->eof) {
        if (p->cap - p->len < NP_READ_CHUNK) {
            size_t ncap = p->cap ? p->cap * 2 : 2 * NP_READ_CHUNK;
            while (ncap - p->len < NP_READ_CHUNK) {
                ncap *= 2;
            }
            p->buf = erealloc(p->buf, ncap);
            p->cap = ncap;
        }
        ssize_t r = read(p->rfd, p->buf + p->len, p->cap - p->len);
        if (r > 0) {
            p->len += (size_t) r;
            continue;
        }
        if (r < 0 && errno == EINTR) {
            continue;
        }
        if (r < 0 && (errno == EAGAIN || errno == EWOULDBLOCK)) {
            break;
        }
        p->eof = true;
    }

    array_init(return_value);
    size_t start = 0;
    char *nul;
    while (start < p->len && (nul = memchr(p->buf + start, '\0', p->len - start)) != NULL) {
        size_t flen = (size_t) (nul - (p->buf + start));
        if (flen > 0) {
            add_next_index_stringl(return_value, p->buf + start, flen);
        }
        start += flen + 1;
    }
    if (start > 0) {
        p->len -= start;
        if (p->len) {
            memmove(p->buf, p->buf + start, p->len);
        }
    }
    /* give memory back after a big frame (screenshots, PDFs) */
    if (p->len == 0 && p->cap > 4 * NP_READ_CHUNK) {
        efree(p->buf);
        p->buf = NULL;
        p->cap = 0;
    }
    if (p->eof && zend_hash_num_elements(Z_ARRVAL_P(return_value)) == 0) {
        zval_ptr_dtor(return_value);
        RETURN_NULL();
    }
}
/* }}} */

PHP_METHOD(NativePlaywright_Native_Pipe, fd)
{
    ZEND_PARSE_PARAMETERS_NONE();
    RETURN_LONG(Z_NP_PIPE_P(ZEND_THIS)->rfd);
}

PHP_METHOD(NativePlaywright_Native_Pipe, pid)
{
    ZEND_PARSE_PARAMETERS_NONE();
    RETURN_LONG(Z_NP_PIPE_P(ZEND_THIS)->pid);
}

PHP_METHOD(NativePlaywright_Native_Pipe, isClosed)
{
    ZEND_PARSE_PARAMETERS_NONE();
    RETURN_BOOL(Z_NP_PIPE_P(ZEND_THIS)->closed);
}

/* {{{ Pipe::close(bool $graceful = true): void */
PHP_METHOD(NativePlaywright_Native_Pipe, close)
{
    bool graceful = true;
    ZEND_PARSE_PARAMETERS_START(0, 1)
        Z_PARAM_OPTIONAL
        Z_PARAM_BOOL(graceful)
    ZEND_PARSE_PARAMETERS_END();
    np_pipe_close(Z_NP_PIPE_P(ZEND_THIS), graceful);
}
/* }}} */

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_np_pipe_spawn, 0, 1, IS_STATIC, 0)
    ZEND_ARG_TYPE_INFO(0, executable, IS_STRING, 0)
    ZEND_ARG_TYPE_INFO_WITH_DEFAULT_VALUE(0, args, IS_ARRAY, 0, "[]")
    ZEND_ARG_TYPE_INFO_WITH_DEFAULT_VALUE(0, userDataDir, IS_STRING, 0, "\"\"")
    ZEND_ARG_TYPE_INFO_WITH_DEFAULT_VALUE(0, env, IS_ARRAY, 1, "null")
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_np_pipe_write, 0, 1, _IS_BOOL, 0)
    ZEND_ARG_TYPE_INFO(0, json, IS_STRING, 0)
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_np_pipe_read, 0, 0, IS_ARRAY, 1)
    ZEND_ARG_TYPE_INFO_WITH_DEFAULT_VALUE(0, timeout, IS_DOUBLE, 0, "0.0")
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_np_pipe_long, 0, 0, IS_LONG, 0)
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_np_pipe_bool, 0, 0, _IS_BOOL, 0)
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_np_pipe_close, 0, 0, IS_VOID, 0)
    ZEND_ARG_TYPE_INFO_WITH_DEFAULT_VALUE(0, graceful, _IS_BOOL, 0, "true")
ZEND_END_ARG_INFO()

static const zend_function_entry np_pipe_methods[] = {
    PHP_ME(NativePlaywright_Native_Pipe, spawn,    arginfo_np_pipe_spawn, ZEND_ACC_PUBLIC | ZEND_ACC_STATIC)
    PHP_ME(NativePlaywright_Native_Pipe, write,    arginfo_np_pipe_write, ZEND_ACC_PUBLIC)
    PHP_ME(NativePlaywright_Native_Pipe, read,     arginfo_np_pipe_read,  ZEND_ACC_PUBLIC)
    PHP_ME(NativePlaywright_Native_Pipe, fd,       arginfo_np_pipe_long,  ZEND_ACC_PUBLIC)
    PHP_ME(NativePlaywright_Native_Pipe, pid,      arginfo_np_pipe_long,  ZEND_ACC_PUBLIC)
    PHP_ME(NativePlaywright_Native_Pipe, isClosed, arginfo_np_pipe_bool,  ZEND_ACC_PUBLIC)
    PHP_ME(NativePlaywright_Native_Pipe, close,    arginfo_np_pipe_close, ZEND_ACC_PUBLIC)
    PHP_FE_END
};

void np_pipe_minit(void)
{
    zend_class_entry ce;
    INIT_NS_CLASS_ENTRY(ce, "NativePlaywright\\Native", "Pipe", np_pipe_methods);
    np_pipe_ce = zend_register_internal_class(&ce);
    np_pipe_ce->ce_flags |= ZEND_ACC_FINAL | ZEND_ACC_NO_DYNAMIC_PROPERTIES | ZEND_ACC_NOT_SERIALIZABLE;
    np_pipe_ce->create_object = np_pipe_create;

    memcpy(&np_pipe_handlers, zend_get_std_object_handlers(), sizeof(zend_object_handlers));
    np_pipe_handlers.offset = offsetof(np_pipe, std);
    np_pipe_handlers.free_obj = np_pipe_free;
    np_pipe_handlers.clone_obj = NULL;
}

# native-playwright stubs

Signatures and docs of everything the `native_playwright` extension provides, for IDE autocompletion
(PhpStorm, Intelephense) and static analysis (PHPStan, Psalm). Never loaded at runtime.

Generated from `src/` by `php tools/gen-stubs.php`; CI checks it is up to date.

- PhpStorm / Intelephense: keep `native_playwright.php` anywhere inside the project (or in `vendor/`).
- PHPStan: `parameters: stubFiles: [path/to/native_playwright.php]` (or `scanFiles`).
- Psalm: `<stubs><file name="path/to/native_playwright.php"/></stubs>`.

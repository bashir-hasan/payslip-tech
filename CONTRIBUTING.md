# Contributing

Thanks for helping. PaySlip.tech is plain PHP 8.1+ with MySQL/MariaDB and no framework or Composer, so it runs on ordinary shared hosting. Please keep it that way.

## Getting started

1. Follow [INSTALL.md](INSTALL.md) to run a local copy (`php -S 127.0.0.1:8000`, a MariaDB database, then open `/install.php`).
2. Tick "create a demo company" during install so you can explore `/demo`.
3. Create a branch, make your change, and check it with `php -l` on every file you touched.

## Guidelines

- One change per pull request, with a short description of what and why.
- Every user-visible string goes through `t()`; add the Bangla text to `core/lang/bn.php` if you can.
- Use PDO prepared statements, escape output with `e()`, and keep CSRF protection on every form.
- Never commit `config.php`, uploads, or real payroll data.
- Add an entry to `core/changelog.php` for user-facing changes.

## Good first issues

Translations, new country payslip terms (`label_presets()`), accessibility fixes, and documentation are all welcome.

By contributing you agree that your contribution may be distributed under the project's license.

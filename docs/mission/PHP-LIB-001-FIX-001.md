# PHP-LIB-001-FIX-001 — README group example

Date: 2026-12-16

## Cause and correction

The nested static closures in the group examples in `README.md` and `README.pt-BR.md` used `$showUser` without capturing it. Both closures now explicitly use `use ($showUser)`. The examples now dispatch a synthetic GET request through the middleware and print the named URL and JSON response. `examples/groups.php` already captured `$showUser` in both closures and needed no change.

## Files changed

- `README.md`
- `README.pt-BR.md`
- `tests/run.php`
- `docs/mission/PHP-LIB-001-FIX-001.md`

The regression test extracts and executes the PHP block from both README sections and `examples/groups.php`; it checks the nested prefixes, named URL, middleware response header, and dynamic route response.

## Validation

- `composer validate --strict`: passed.
- `composer install --no-interaction --prefer-dist`: passed.
- `composer test`: 17 passed, 0 failed (PHP 8.5.13).
- `php -l`: passed for all 11 source, test, and example PHP files (PHP 8.5.13).
- Packagist consumer: `composer require gouveatech/router --no-interaction --no-progress` installed public version `v1.0.0`; Composer reports the source commit as `1e07bf45d17b4756664e856a34b702fb50e388f8` and the distribution as the GitHub release archive.
- Consumer smoke test: PSR-4 autoload, nested groups/prefixes, GET `/api/v1/users/42`, middleware header, JSON response, and named URL all passed.
- GitHub Actions PHP 8.1–8.5 results for this correction: pending push and CI completion.
- Final GouveaTech Code Audit and commit metadata audit: pending pre-commit/push checks.

## Versioning

This fix changes documentation and tests only. Per mission scope, it is intended for a normal push to `main`; the published `v1.0.0` tag and release will remain unchanged. No runtime package code or commercial system was changed.

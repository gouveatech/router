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
- GitHub Actions run [49801720715](https://github.com/gouveatech/router/actions/runs/49801720715): PHP 8.1, 8.2, 8.3, 8.4, and 8.5 all passed `composer validate --strict`, `composer install`, and `composer test`.
- GouveaTech Code Audit `scan --changed`: 0 findings across the 4 changed files.
- GouveaTech Code Audit `git-meta` for `origin/main..HEAD` before push: 1 commit checked, 0 findings.
- Commit pushed to `main`: `350430ac27702be9c0240e2b7c9ea410e8eaec61` (`fix(router): capture nested README handler in groups`).
- Remote `main` was confirmed at that SHA. Remote `v1.0.0` remains peeled to `1e07bf45d17b4756664e856a34b702fb50e388f8`.

## Versioning

This fix changes documentation and tests only. It was published by normal push to `main`; the published `v1.0.0` tag and release remain unchanged. No `v1.0.1` release was needed because no distributed runtime code changed. No runtime package code or commercial system was changed.

# PHP-LIB-001 — GouveaTech Router

Date: 2026-12-16
Scope: standalone PHP library only. No commercial SaaS or production application was changed.

## Implementation

Package metadata and PSR-4 autoloading are in `composer.json`. Runtime code has no third-party dependencies and requires PHP 8.1 or newer. The library includes request and response values, path validation, route registration, constraints, nested groups, middleware, named URLs, and HTTP dispatch including `HEAD`, `OPTIONS`, `404`, and `405` behavior.

English and Brazilian Portuguese API documentation, MIT license, contribution/security guidance, changelog, runnable examples, and PHP 8.1–8.5 CI configuration are included. Tests, CI configuration, Composer lock files, and mission reports are excluded from Composer archive exports by `.gitattributes`.

## Validation

- `composer validate --strict`: passed.
- `composer test`: 16 tests passed, 0 failed (PHP 8.5.13).
- `php -l`: passed for all 11 PHP source, test, and example files (PHP 8.5.13).
- External clean Composer consumer using a local `path` repository: install, PSR-4 autoload, and synthetic request dispatch passed. This is not a Packagist install.
- GitHub Actions run for tag `v1.0.0`: all five matrix jobs passed on PHP 8.1, 8.2, 8.3, 8.4, and 8.5: <https://github.com/gouveatech/router/actions/runs/49796288500>.
- `gtaudit.py scan --changed`: the original 21 files and final 4-file documentation/example update each had 0 findings. The follow-up changelog/report commit receives a separate pre-commit scan.
- Git metadata audit: the tagged source commit was checked with 0 findings; the follow-up commit is audited before push.

## GitHub publication

- Public repository: <https://github.com/gouveatech/router>.
- Source commit: `1e07bf45d17b4756664e856a34b702fb50e388f8`, authored and committed by the authorized Angelo Gouvea identity.
- Normal push of `main` and annotated tag `v1.0.0` succeeded. The tag resolves to the source commit above.
- Public stable release: <https://github.com/gouveatech/router/releases/tag/v1.0.0>.
- GitHub Actions completed successfully for both the branch push and the release tag push.

## Packagist status

`composer show --all gouveatech/router` queried Packagist and returned “Package not found.” The command `composer require gouveatech/router` was not run because the package is not indexed.

The Composer authentication configuration available in this environment has no Packagist username/token fields, and no Packagist connector or authenticated submission session is exposed. Packagist's `create-package` endpoint requires an authenticated main API token. Registration, indexing, automatic update hook setup, and a public `composer require` verification remain pending until the package is submitted through an authorized Packagist session.

No Packagist credential was requested or improvised. No deployment or change to KAFLOW, GT Agency, or another commercial system was performed.

# Security policy

## Supported versions

Security fixes are made against the latest stable release. Users should upgrade to the latest stable version when a fix is announced.

## Reporting a vulnerability

Please do not report exploitable vulnerabilities in a public issue. Use GitHub's private vulnerability reporting for this repository when it is enabled:

<https://github.com/gouveatech/router/security/advisories/new>

Include the affected version, a concise impact description, and a minimal reproduction that uses synthetic data. Do not include credentials or real customer information. The maintainers will coordinate a fix and disclosure through the private advisory.

## Security boundaries

The router validates request-target syntax, path segments, route constraints, and response headers. Applications remain responsible for authentication, authorization, CSRF protection, business validation, exception handling, and safe use of request bodies and query parameters. This package does not install a tracking or advertising pixel and does not collect analytics.

# Contributing

Contributions are welcome through issues and pull requests in the public repository.

## Before opening a pull request

1. Keep changes focused and compatible with PHP 8.1 or newer.
2. Do not add runtime dependencies without a clear need.
3. Add or update tests for behavior changes and security-sensitive input handling.
4. Run `composer validate --strict`, `composer test`, and PHP syntax checks for changed files.
5. Update both `README.md` and `README.pt-BR.md` when changing the public API.

The project uses PSR-4 autoloading, strict types, typed public APIs, and immutable response helpers. Route handlers and middleware must return `GouveaTech\Router\Response` instances. Exceptions are not converted to responses by the library.

Please do not include secrets, private customer data, generated dependency directories, or unrelated formatting changes. By submitting a contribution, you agree that it may be distributed under the MIT License included in this repository.

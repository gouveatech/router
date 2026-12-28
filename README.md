# GouveaTech Router

A small, dependency-free HTTP router for PHP applications. It provides explicit route registration, request dispatch, middleware, named routes, URL generation, and predictable handling of `HEAD`, `OPTIONS`, `404`, and `405` responses.

## Requirements

- PHP 8.1 or newer.
- Composer 2.
- No runtime dependencies or framework integration required.

## Installation

```sh
composer require gouveatech/router:^2.0.0
```

## Quick start

```php
<?php

declare(strict_types=1);

use GouveaTech\Router\Request;
use GouveaTech\Router\Response;
use GouveaTech\Router\Router;

require __DIR__ . '/vendor/autoload.php';

$router = new Router();

$router->get('/health', static fn (Request $request, array $parameters): Response =>
    Response::json(['status' => 'ok'])
);

$router->get('/users/{id}', static fn (Request $request, array $parameters): Response =>
    Response::json(['id' => $parameters['id']])
)->whereNumber('id')->name('users.show');

$response = $router->dispatch(Request::fromGlobals());
$response->send();
```

The application remains responsible for its front controller, web server rewrite rules, error logging, and exception reporting. Handler and middleware exceptions are allowed to reach the application.

## Routes and parameters

Register `GET`, `POST`, `PUT`, `PATCH`, `DELETE`, `HEAD`, and `OPTIONS` routes with the corresponding methods on `Router` or `RouteGroup`:

```php
$router->post('/users', $createUser);
$router->put('/users/{id}', $replaceUser)->whereNumber('id');
$router->patch('/users/{id}', $updateUser)->whereNumber('id');
$router->delete('/users/{id}', $deleteUser)->whereNumber('id');
```

Parameters occupy a complete path segment and use names such as `{id}` or `{slug}`. Handlers receive the `Request` and an associative array of decoded parameter values. Percent escapes are decoded once. Encoded slash and backslash characters, dot segments, malformed escapes, repeated separators, control characters, and non-origin-form request targets are rejected with `400 Bad Request`.

Constraints are regular-expression bodies without delimiters. The router anchors each constraint to the complete segment and applies PCRE match and depth limits:

```php
$router->get('/articles/{slug}', $showArticle)
    ->whereSlug('slug')
    ->name('articles.show');

$router->get('/orders/{id}', $showOrder)->where('id', '[A-Z]{2}-[0-9]+');
```

Convenience constraints are `whereNumber()`, `whereAlpha()`, and `whereSlug()`. A constraint mismatch means the route does not match. A missing path returns `404`; a known path with no matching method returns `405` and an `Allow` header.

Static routes take precedence over parameter routes according to the number of static segments. If matching routes have equal specificity, registration order decides the winner. Two routes with the same method and parameter/static segment shape cannot be registered; put alternatives in a single route and use a constraint.

Trailing slashes are canonicalized, so `/users` and `/users/` match the same route. Repeated separators are rejected.

## Groups and middleware

Groups compose prefixes, middleware, and route-name prefixes. Middleware runs in the order it is declared, from outer group to inner group to route middleware; the response unwinds in reverse order.

```php
<?php

declare(strict_types=1);

use GouveaTech\Router\Request;
use GouveaTech\Router\Response;
use GouveaTech\Router\RouteGroup;
use GouveaTech\Router\Router;

require __DIR__ . '/vendor/autoload.php';

$router = new Router();

$requireApiKey = static function (Request $request, callable $next): Response {
    if ($request->header('X-Api-Key') !== 'example-key') {
        return Response::text('Unauthorized', 401);
    }

    return $next($request);
};

$showUser = static fn (Request $request, array $parameters): Response =>
    Response::json(['id' => $parameters['id']]);

$router->group('/api', static function (RouteGroup $api) use ($showUser): void {
    $api->group('/v1', static function (RouteGroup $v1) use ($showUser): void {
        $v1->get('/users/{id}', $showUser)
            ->whereNumber('id')
            ->name('users.show');
    }, namePrefix: 'v1');
}, [$requireApiKey], 'api');

$response = $router->dispatch(new Request(
    'GET',
    '/api/v1/users/42',
    ['X-Api-Key' => 'example-key'],
));
fwrite(STDOUT, $router->url('api.v1.users.show', ['id' => 42]) . PHP_EOL);
$response->send();
```

A middleware may be a callable with signature `function (Request $request, callable $next): Response` or an implementation of `MiddlewareInterface`. A middleware can return a response without calling `$next`. Route handlers use `function (Request $request, array $parameters): Response` and must return a `Response`.

See the runnable [nested group and middleware example](examples/groups.php).

## Named routes and URL generation

```php
$url = $router->url('api.v1.users.show', ['id' => 42], ['tab' => 'profile']);
// /api/v1/users/42?tab=profile
```

Generation requires every route parameter, rejects unknown parameters, validates constraints, and percent-encodes path values. Query values are encoded with RFC 3986 rules.

## HTTP behavior

- `HEAD` uses an explicitly registered `HEAD` route, or falls back to `GET`; the returned response body is suppressed.
- `Response` rejects bodies for `1xx`, `204`, `205`, and `304` status codes.
- `OPTIONS` is dispatched to an explicit route when present. Otherwise, a known path receives `204 No Content` with an `Allow` header.
- `OPTIONS *` returns the methods registered on the router.
- `404` and `405` responses are plain text. A `405` response includes `Allow`.
- Invalid request-target syntax returns `400`.
- The router does not implement authentication, authorization, sessions, query parsing, or framework-specific response adapters.

`Request::fromGlobals()` reads the current PHP request method, URI, headers, and body. For tests or custom server integrations, construct `Request` directly. `Response` includes `text()`, `json()`, `empty()`, `redirect()`, immutable `withStatus()`, `withHeader()`, and `withBody()` helpers.

## Public API reference

### `Request`

- `new Request(string $method, string $target, array $headers = [], string $body = '')` creates a request value. `dispatch()` validates the method and request target.
- `Request::fromGlobals(): Request` reads PHP globals and `php://input`.
- `method(): string`, `target(): string`, `headers(): array`, and `body(): string` return the original request values.
- `header(string $name): ?string` performs a case-insensitive header lookup.
- `pathSegments(): array` returns once-decoded, validated path segments; it throws `InvalidArgumentException` for an invalid target.
- `path(): string` returns the normalized decoded path without the query string.
- `isAsteriskForm(): bool` identifies the `OPTIONS *` request-target form.

### `Router`, `RouteGroup`, and `Route`

- `new Router()` creates an empty router. `dispatch(Request): Response` performs matching and middleware execution.
- `get()`, `post()`, `put()`, `patch()`, `delete()`, `head()`, and `options()` register a route and return its `Route` for fluent configuration.
- `group(string $prefix, callable $callback, array $middlewares = [], string $namePrefix = ''): void` creates a nested `RouteGroup` for the callback.
- `Route::where(string $parameter, string $pattern): Route` sets a segment constraint. `whereNumber()`, `whereAlpha()`, and `whereSlug()` are shortcuts.
- `Route::name(string $name): Route` assigns a unique name, with any group name prefix prepended.
- `Route::middleware(callable|MiddlewareInterface ...$middlewares): Route` appends route middleware. `middlewares(): array` returns the route's configured middleware list.
- `Router::url(string $name, array $parameters = [], array $query = []): string` builds a relative URL for a named route.

### `Response` and `MiddlewareInterface`

- `new Response(int $statusCode = 200, array $headers = [], string $body = '')` creates a response and validates status and headers.
- `Response::text(string $body, int $statusCode = 200, array $headers = []): Response`, `Response::json(mixed $data, int $statusCode = 200, array $headers = []): Response`, `Response::empty(int $statusCode = 204, array $headers = []): Response`, and `Response::redirect(string $location, int $statusCode = 302): Response` create common responses. `json()` throws `JsonException` when the data cannot be encoded.
- `statusCode(): int`, `headers(): array`, `header(string $name): ?string`, and `body(): string` read response values.
- `withStatus(int $statusCode): Response`, `withHeader(string $name, string $value): Response`, and `withBody(string $body): Response` return new response instances. `withoutBody(): Response` returns a bodyless response and calculates `Content-Length` for body-capable responses when absent. `send(): void` sends the status and headers, then the body.
- `MiddlewareInterface::process(Request $request, callable $next): Response` defines object middleware. Callable middleware uses the same arguments and return type.

## Testing

```sh
composer install
composer test
```

The repository test runner has no test-framework dependency. CI runs the same suite on PHP 8.1 through 8.5.

## License

Version `2.0.0` is distributed under the source-available terms in [LICENSE](LICENSE): MIT, Commons Clause 1.0, and GouveaTech Commercial Integration and Attribution Addendum 1.0. The published `v1.0.0` release remains under its original MIT terms. This combined license is not an Open Source license approved by the Open Source Initiative.

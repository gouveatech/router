<?php

declare(strict_types=1);

namespace GouveaTech\Router;

use InvalidArgumentException;
use LogicException;
use UnexpectedValueException;

final class Router extends RouteRegistrar
{
    private const REGISTERABLE_METHODS = [
        'GET',
        'POST',
        'PUT',
        'PATCH',
        'DELETE',
        'HEAD',
        'OPTIONS',
    ];

    /** @var list<string> */
    private const ALLOW_ORDER = [
        'GET',
        'HEAD',
        'POST',
        'PUT',
        'PATCH',
        'DELETE',
        'OPTIONS',
    ];

    /** @var list<Route> */
    private array $routes = [];

    /** @var array<string, Route> */
    private array $namedRoutes = [];

    public function __construct()
    {
        parent::__construct($this, '', [], '');
    }

    /**
     * @param list<callable|MiddlewareInterface> $middlewares
     *
     * @internal
     */
    public function registerRoute(
        string $method,
        string $path,
        callable $handler,
        array $middlewares,
        string $namePrefix,
    ): Route {
        if (!in_array($method, self::REGISTERABLE_METHODS, true)) {
            throw new InvalidArgumentException('Unsupported route method "' . $method . '".');
        }

        foreach ($middlewares as $middleware) {
            if (!is_callable($middleware) && !$middleware instanceof MiddlewareInterface) {
                throw new InvalidArgumentException('Middleware must be callable or implement MiddlewareInterface.');
            }
        }

        $route = new Route($this, $method, $path, $handler, $middlewares, $namePrefix);
        foreach ($this->routes as $existing) {
            if ($existing->method() === $method && $existing->isSameShape($route)) {
                throw new LogicException(
                    'A route with the same method and path shape is already registered. Add one route and use a parameter constraint.',
                );
            }
        }

        $this->routes[] = $route;

        return $route;
    }

    /** @internal */
    public function registerRouteName(string $name, Route $route): void
    {
        if (
            preg_match('/\A[A-Za-z0-9_.:-]+\z/D', $name) !== 1
            || str_starts_with($name, '.')
            || str_ends_with($name, '.')
        ) {
            throw new InvalidArgumentException('Route names may contain letters, numbers, dots, underscores, colons, and hyphens.');
        }

        if (isset($this->namedRoutes[$name])) {
            throw new LogicException('The route name "' . $name . '" is already in use.');
        }

        $this->namedRoutes[$name] = $route;
    }

    /**
     * Generate a URL for a named route.
     *
     * @param array<string, mixed> $parameters
     * @param array<string|int, mixed> $query
     */
    public function url(string $name, array $parameters = [], array $query = []): string
    {
        if (!isset($this->namedRoutes[$name])) {
            throw new InvalidArgumentException('Unknown route name "' . $name . '".');
        }

        return $this->namedRoutes[$name]->buildUrl($parameters, $query);
    }

    public function dispatch(Request $request): Response
    {
        if (!$request->hasValidMethodToken()) {
            return self::errorResponse(400, 'Bad Request');
        }

        if ($request->isAsteriskForm()) {
            if ($request->method() !== 'OPTIONS') {
                return self::errorResponse(400, 'Bad Request');
            }

            return Response::empty(204, ['Allow' => implode(', ', $this->allMethods())]);
        }

        try {
            $segments = $request->pathSegments();
        } catch (InvalidArgumentException) {
            return self::errorResponse(400, 'Bad Request');
        }

        $match = $this->findMatch($request->method(), $segments);
        if ($match === null && $request->method() === 'HEAD') {
            $match = $this->findMatch('GET', $segments);
        }

        if ($match !== null) {
            $response = $this->runPipeline(
                $match['route'],
                $request,
                $match['parameters'],
            );

            return $request->method() === 'HEAD'
                ? $response->withoutBody()
                : $response;
        }

        $allow = $this->allowedMethodsFor($segments);
        if ($allow === []) {
            return self::errorResponse(404, 'Not Found');
        }

        if ($request->method() === 'OPTIONS') {
            return Response::empty(204, ['Allow' => implode(', ', $allow)]);
        }

        return Response::text(
            'Method Not Allowed',
            405,
            ['Allow' => implode(', ', $allow)],
        );
    }

    /**
     * @param list<string> $segments
     * @return array{route: Route, parameters: array<string, string>}|null
     */
    private function findMatch(string $method, array $segments): ?array
    {
        $bestMatch = null;
        $bestSpecificity = -1;

        foreach ($this->routes as $route) {
            if ($route->method() !== $method) {
                continue;
            }

            $parameters = $route->match($segments);
            if ($parameters === null) {
                continue;
            }

            $specificity = $route->staticSegmentCount();
            if ($specificity > $bestSpecificity) {
                $bestMatch = [
                    'route' => $route,
                    'parameters' => $parameters,
                ];
                $bestSpecificity = $specificity;
            }
        }

        return $bestMatch;
    }

    /**
     * @param list<string> $segments
     * @return list<string>
     */
    private function allowedMethodsFor(array $segments): array
    {
        $methods = [];
        foreach ($this->routes as $route) {
            if ($route->match($segments) !== null) {
                $methods[$route->method()] = true;
            }
        }

        if ($methods === []) {
            return [];
        }

        if (isset($methods['GET'])) {
            $methods['HEAD'] = true;
        }
        $methods['OPTIONS'] = true;

        return array_values(array_filter(
            self::ALLOW_ORDER,
            static fn (string $method): bool => isset($methods[$method]),
        ));
    }

    /** @return list<string> */
    private function allMethods(): array
    {
        $methods = [];
        foreach ($this->routes as $route) {
            $methods[$route->method()] = true;
        }

        if (isset($methods['GET'])) {
            $methods['HEAD'] = true;
        }
        $methods['OPTIONS'] = true;

        return array_values(array_filter(
            self::ALLOW_ORDER,
            static fn (string $method): bool => isset($methods[$method]),
        ));
    }

    /**
     * @param array<string, string> $parameters
     */
    private function runPipeline(Route $route, Request $request, array $parameters): Response
    {
        $next = static function (Request $currentRequest) use ($route, $parameters): Response {
            $response = $route->invoke($currentRequest, $parameters);
            if (!$response instanceof Response) {
                throw new UnexpectedValueException('A route handler must return a Response instance.');
            }

            return $response;
        };

        foreach (array_reverse($route->middlewares()) as $middleware) {
            $nextMiddleware = $next;
            $next = static function (Request $currentRequest) use ($middleware, $nextMiddleware): Response {
                if ($middleware instanceof MiddlewareInterface) {
                    $response = $middleware->process($currentRequest, $nextMiddleware);
                } else {
                    $response = $middleware($currentRequest, $nextMiddleware);
                }

                if (!$response instanceof Response) {
                    throw new UnexpectedValueException('Middleware must return a Response instance.');
                }

                return $response;
            };
        }

        return $next($request);
    }

    private static function errorResponse(int $statusCode, string $message): Response
    {
        return Response::text($message, $statusCode);
    }
}
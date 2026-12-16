<?php

declare(strict_types=1);

namespace GouveaTech\Router;

use GouveaTech\Router\Internal\Path;
use InvalidArgumentException;

abstract class RouteRegistrar
{
    /**
     * @param list<callable|MiddlewareInterface> $middlewares
     */
    public function __construct(
        protected Router $router,
        protected string $prefix,
        protected array $middlewares,
        protected string $namePrefix,
    ) {
    }

    public function get(string $path, callable $handler): Route
    {
        return $this->add('GET', $path, $handler);
    }

    public function post(string $path, callable $handler): Route
    {
        return $this->add('POST', $path, $handler);
    }

    public function put(string $path, callable $handler): Route
    {
        return $this->add('PUT', $path, $handler);
    }

    public function patch(string $path, callable $handler): Route
    {
        return $this->add('PATCH', $path, $handler);
    }

    public function delete(string $path, callable $handler): Route
    {
        return $this->add('DELETE', $path, $handler);
    }

    public function head(string $path, callable $handler): Route
    {
        return $this->add('HEAD', $path, $handler);
    }

    public function options(string $path, callable $handler): Route
    {
        return $this->add('OPTIONS', $path, $handler);
    }

    /**
     * Create a nested group.
     *
     * @param list<callable|MiddlewareInterface> $middlewares
     */
    public function group(
        string $prefix,
        callable $callback,
        array $middlewares = [],
        string $namePrefix = '',
    ): void {
        foreach ($middlewares as $middleware) {
            if (!is_callable($middleware) && !$middleware instanceof MiddlewareInterface) {
                throw new InvalidArgumentException('Group middleware must be callable or implement MiddlewareInterface.');
            }
        }

        $combinedPrefix = $this->combinePath($this->prefix, $prefix);
        $combinedNamePrefix = self::combineNamePrefixes($this->namePrefix, $namePrefix);
        $group = new RouteGroup(
            $this->router,
            $combinedPrefix,
            array_merge($this->middlewares, $middlewares),
            $combinedNamePrefix,
        );

        $callback($group);
    }

    protected function add(string $method, string $path, callable $handler): Route
    {
        $fullPath = $this->combinePath($this->prefix, $path);

        return $this->router->registerRoute(
            $method,
            $fullPath,
            $handler,
            $this->middlewares,
            $this->namePrefix,
        );
    }

    private function combinePath(string $prefix, string $path): string
    {
        $normalizedPath = Path::canonicalRoutePattern($path);

        if ($prefix === '' || $prefix === '/') {
            return $normalizedPath;
        }

        if ($normalizedPath === '/') {
            return Path::canonicalRoutePattern($prefix);
        }

        return Path::canonicalRoutePattern(rtrim($prefix, '/') . $normalizedPath);
    }

    private static function combineNamePrefixes(string $current, string $next): string
    {
        if ($next !== '' && preg_match('/\A[A-Za-z0-9_.:-]+\z/D', $next) !== 1) {
            throw new InvalidArgumentException('A group name prefix may contain letters, numbers, dots, underscores, colons, and hyphens.');
        }

        $next = trim($next, '.');
        if ($current === '') {
            return $next;
        }
        if ($next === '') {
            return $current;
        }

        return $current . '.' . $next;
    }
}
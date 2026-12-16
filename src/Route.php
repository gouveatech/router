<?php

declare(strict_types=1);

namespace GouveaTech\Router;

use Closure;
use GouveaTech\Router\Internal\Path;
use InvalidArgumentException;
use LogicException;
use Stringable;

final class Route
{
    private Closure $handler;

    /**
     * @var list<array{static: string}|array{parameter: string}>
     */
    private array $segments = [];

    /** @var list<string> */
    private array $parameterNames = [];

    /** @var array<string, string> */
    private array $constraints = [];

    /** @var list<callable|MiddlewareInterface> */
    private array $middlewares;

    private ?string $routeName = null;

    /**
     * @param list<callable|MiddlewareInterface> $middlewares
     */
    public function __construct(
        private Router $router,
        private string $httpMethod,
        string $path,
        callable $handler,
        array $middlewares,
        private string $namePrefix,
    ) {
        $this->handler = Closure::fromCallable($handler);
        $this->middlewares = $middlewares;

        foreach (Path::routeSegments($path) as $segment) {
            if (str_contains($segment, '{') || str_contains($segment, '}')) {
                if (preg_match('/\A\{([A-Za-z_][A-Za-z0-9_]*)\}\z/D', $segment, $matches) !== 1) {
                    throw new InvalidArgumentException('Route parameters must occupy a whole path segment and use a valid name.');
                }

                $parameter = $matches[1];
                if (in_array($parameter, $this->parameterNames, true)) {
                    throw new InvalidArgumentException('A route cannot declare the same parameter more than once.');
                }

                $this->parameterNames[] = $parameter;
                $this->segments[] = ['parameter' => $parameter];
                continue;
            }

            $this->segments[] = ['static' => $segment];
        }
    }

    public function method(): string
    {
        return $this->httpMethod;
    }

    public function name(string $name): self
    {
        if ($this->routeName !== null) {
            throw new LogicException('A route name can only be set once.');
        }

        $fullName = $this->namePrefix === ''
            ? $name
            : $this->namePrefix . '.' . $name;

        $this->router->registerRouteName($fullName, $this);
        $this->routeName = $fullName;

        return $this;
    }

    public function where(string $parameter, string $regularExpression): self
    {
        if (!in_array($parameter, $this->parameterNames, true)) {
            throw new InvalidArgumentException('The route does not declare parameter "' . $parameter . '".');
        }

        if ($regularExpression === '' || strlen($regularExpression) > 256) {
            throw new InvalidArgumentException('A route constraint must contain between 1 and 256 bytes.');
        }

        $escapedDelimiter = str_replace('~', '\~', $regularExpression);
        $pattern = '~(*LIMIT_MATCH=10000)(*LIMIT_DEPTH=1000)\A(?:' . $escapedDelimiter . ')\z~u';
        $warning = null;

        set_error_handler(
            static function (int $_severity, string $message) use (&$warning): bool {
                $warning = $message;

                return true;
            },
        );

        try {
            $result = preg_match($pattern, '');
        } finally {
            restore_error_handler();
        }

        if ($result === false) {
            throw new InvalidArgumentException(
                'Invalid route constraint' . ($warning === null ? '.' : ': ' . $warning),
            );
        }

        $this->constraints[$parameter] = $pattern;

        return $this;
    }

    public function whereNumber(string $parameter): self
    {
        return $this->where($parameter, '[0-9]+');
    }

    public function whereAlpha(string $parameter): self
    {
        return $this->where($parameter, '[A-Za-z]+');
    }

    public function whereSlug(string $parameter): self
    {
        return $this->where($parameter, '[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*');
    }

    /**
     * @param callable|MiddlewareInterface ...$middlewares
     */
    public function middleware(callable|MiddlewareInterface ...$middlewares): self
    {
        foreach ($middlewares as $middleware) {
            $this->middlewares[] = $middleware;
        }

        return $this;
    }

    /** @return list<callable|MiddlewareInterface> */
    public function middlewares(): array
    {
        return $this->middlewares;
    }

    /**
     * @param list<string> $requestSegments
     * @return array<string, string>|null
     */
    public function match(array $requestSegments): ?array
    {
        if (count($requestSegments) !== count($this->segments)) {
            return null;
        }

        $parameters = [];

        foreach ($this->segments as $index => $routeSegment) {
            $requestSegment = $requestSegments[$index];

            if (isset($routeSegment['static'])) {
                if ($routeSegment['static'] !== $requestSegment) {
                    return null;
                }

                continue;
            }

            $name = $routeSegment['parameter'];
            if (
                isset($this->constraints[$name])
                && preg_match($this->constraints[$name], $requestSegment) !== 1
            ) {
                return null;
            }

            $parameters[$name] = $requestSegment;
        }

        return $parameters;
    }

    public function isSameShape(self $other): bool
    {
        if (count($this->segments) !== count($other->segments)) {
            return false;
        }

        foreach ($this->segments as $index => $segment) {
            $otherSegment = $other->segments[$index];

            if (isset($segment['static']) !== isset($otherSegment['static'])) {
                return false;
            }

            if (isset($segment['static']) && $segment['static'] !== $otherSegment['static']) {
                return false;
            }
        }

        return true;
    }

    public function staticSegmentCount(): int
    {
        $count = 0;
        foreach ($this->segments as $segment) {
            if (isset($segment['static'])) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * @param array<string, mixed> $parameters
     * @param array<string|int, mixed> $query
     */
    public function buildUrl(array $parameters = [], array $query = []): string
    {
        $unknown = array_diff(array_keys($parameters), $this->parameterNames);
        if ($unknown !== []) {
            throw new InvalidArgumentException(
                'Unknown route parameter(s): ' . implode(', ', array_map('strval', $unknown)),
            );
        }

        $parts = [];
        foreach ($this->segments as $segment) {
            if (isset($segment['static'])) {
                $parts[] = rawurlencode($segment['static']);
                continue;
            }

            $name = $segment['parameter'];
            if (!array_key_exists($name, $parameters)) {
                throw new InvalidArgumentException('Missing route parameter "' . $name . '".');
            }

            $value = $parameters[$name];
            if ($value instanceof Stringable) {
                $value = (string) $value;
            } elseif (!is_string($value) && !is_int($value) && !is_float($value)) {
                throw new InvalidArgumentException('Route parameters must be strings, numbers, or Stringable values.');
            }

            $value = (string) $value;
            Path::assertSafeDecodedSegment($value);

            if (
                isset($this->constraints[$name])
                && preg_match($this->constraints[$name], $value) !== 1
            ) {
                throw new InvalidArgumentException('The value for route parameter "' . $name . '" does not satisfy its constraint.');
            }

            $parts[] = rawurlencode($value);
        }

        $url = '/' . implode('/', $parts);
        $queryString = http_build_query($query, '', '&', PHP_QUERY_RFC3986);

        return $queryString === '' ? $url : $url . '?' . $queryString;
    }

    /** @param array<string, string> $parameters */
    public function invoke(Request $request, array $parameters): mixed
    {
        return ($this->handler)($request, $parameters);
    }
}
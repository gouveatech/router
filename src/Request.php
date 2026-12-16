<?php

declare(strict_types=1);

namespace GouveaTech\Router;

use GouveaTech\Router\Internal\Path;

final class Request
{
    /** @param array<string, string> $headers */
    public function __construct(
        private string $method,
        private string $target,
        private array $headers = [],
        private string $body = '',
    ) {
    }

    public static function fromGlobals(): self
    {
        $headers = [];

        if (function_exists('getallheaders')) {
            $serverHeaders = getallheaders();
            if (is_array($serverHeaders)) {
                foreach ($serverHeaders as $name => $value) {
                    if (is_string($name) && (is_string($value) || is_numeric($value))) {
                        $headers[$name] = (string) $value;
                    }
                }
            }
        }

        if ($headers === []) {
            foreach ($_SERVER as $name => $value) {
                if (!is_string($value)) {
                    continue;
                }

                if (str_starts_with($name, 'HTTP_')) {
                    $headerName = str_replace('_', '-', strtolower(substr($name, 5)));
                    $headers[$headerName] = $value;
                } elseif (in_array($name, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                    $headers[str_replace('_', '-', strtolower($name))] = $value;
                }
            }
        }

        $body = file_get_contents('php://input');

        return new self(
            (string) ($_SERVER['REQUEST_METHOD'] ?? ''),
            (string) ($_SERVER['REQUEST_URI'] ?? ''),
            $headers,
            $body === false ? '' : $body,
        );
    }

    public function method(): string
    {
        return $this->method;
    }

    public function target(): string
    {
        return $this->target;
    }

    public function isAsteriskForm(): bool
    {
        return $this->target === '*';
    }

    public function hasValidMethodToken(): bool
    {
        $tokenPattern = '~\A[!#$%&\'*+\-.^_\x60|0-9A-Za-z\~]+\z~D';

        return preg_match($tokenPattern, $this->method) === 1;
    }

    /** @return list<string> */
    public function pathSegments(): array
    {
        return Path::requestSegments($this->target);
    }

    public function path(): string
    {
        return '/' . implode('/', $this->pathSegments());
    }

    public function header(string $name): ?string
    {
        foreach ($this->headers as $headerName => $value) {
            if (strcasecmp($headerName, $name) === 0) {
                return $value;
            }
        }

        return null;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }

    public function body(): string
    {
        return $this->body;
    }
}
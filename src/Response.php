<?php

declare(strict_types=1);

namespace GouveaTech\Router;

use InvalidArgumentException;
use JsonException;

final class Response
{
    /** @param array<string, string> $headers */
    public function __construct(
        private int $statusCode = 200,
        private array $headers = [],
        private string $body = '',
    ) {
        if ($statusCode < 100 || $statusCode > 599) {
            throw new InvalidArgumentException('The HTTP status code must be between 100 and 599.');
        }

        if (self::bodyIsForbidden($statusCode) && $body !== '') {
            throw new InvalidArgumentException('This HTTP status code cannot carry a response body.');
        }

        $normalized = [];
        foreach ($headers as $name => $value) {
            if (!is_string($name) || !is_string($value)) {
                throw new InvalidArgumentException('Response headers must be string name/value pairs.');
            }

            self::assertHeader($name, $value);
            foreach (array_keys($normalized) as $existingName) {
                if (strcasecmp($existingName, $name) === 0) {
                    throw new InvalidArgumentException('Response header names must be unique, ignoring case.');
                }
            }

            $normalized[$name] = $value;
        }

        $this->headers = $normalized;
    }

    public static function text(string $body, int $statusCode = 200, array $headers = []): self
    {
        return self::withDefaultContentType(
            $body,
            $statusCode,
            $headers,
            'text/plain; charset=utf-8',
        );
    }

    /** @throws JsonException */
    public static function json(mixed $data, int $statusCode = 200, array $headers = []): self
    {
        $body = json_encode(
            $data,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );

        return self::withDefaultContentType(
            $body,
            $statusCode,
            $headers,
            'application/json; charset=utf-8',
        );
    }

    /** @param array<string, string> $headers */
    public static function empty(int $statusCode = 204, array $headers = []): self
    {
        return new self($statusCode, $headers);
    }

    public static function redirect(string $location, int $statusCode = 302): self
    {
        return (new self($statusCode))->withHeader('Location', $location);
    }

    public function statusCode(): int
    {
        return $this->statusCode;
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

    public function withStatus(int $statusCode): self
    {
        return new self($statusCode, $this->headers, $this->body);
    }

    public function withHeader(string $name, string $value): self
    {
        self::assertHeader($name, $value);

        $headers = [];
        foreach ($this->headers as $headerName => $headerValue) {
            if (strcasecmp($headerName, $name) !== 0) {
                $headers[$headerName] = $headerValue;
            }
        }
        $headers[$name] = $value;

        return new self($this->statusCode, $headers, $this->body);
    }

    public function withBody(string $body): self
    {
        return new self($this->statusCode, $this->headers, $body);
    }

    public function withoutBody(): self
    {
        if (self::bodyIsForbidden($this->statusCode)) {
            return new self($this->statusCode, $this->headers, '');
        }

        $response = $this;
        if ($response->header('Content-Length') === null) {
            $response = $response->withHeader('Content-Length', (string) strlen($response->body));
        }

        return new self($response->statusCode, $response->headers, '');
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->statusCode);
            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value, true);
            }
        }

        echo $this->body;
    }

    /** @param array<string, string> $headers */
    private static function withDefaultContentType(
        string $body,
        int $statusCode,
        array $headers,
        string $contentType,
    ): self {
        foreach ($headers as $name => $_value) {
            if (is_string($name) && strcasecmp($name, 'Content-Type') === 0) {
                return new self($statusCode, $headers, $body);
            }
        }

        $headers['Content-Type'] = $contentType;

        return new self($statusCode, $headers, $body);
    }

    private static function assertHeader(string $name, string $value): void
    {
        $tokenPattern = '~\A[!#$%&\'*+\-.^_\x60|0-9A-Za-z\~]+\z~D';

        if (preg_match($tokenPattern, $name) !== 1) {
            throw new InvalidArgumentException('Invalid HTTP header name.');
        }

        if (preg_match('/[\x00-\x08\x0A-\x1F\x7F]/', $value) === 1) {
            throw new InvalidArgumentException('HTTP header values cannot contain control characters.');
        }
    }

    private static function bodyIsForbidden(int $statusCode): bool
    {
        return $statusCode < 200 || in_array($statusCode, [204, 205, 304], true);
    }
}

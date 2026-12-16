<?php

declare(strict_types=1);

namespace GouveaTech\Router\Internal;

use InvalidArgumentException;

final class Path
{
    private const MAX_REQUEST_TARGET_BYTES = 8192;
    private const MAX_ROUTE_BYTES = 4096;
    private const MAX_SEGMENT_BYTES = 2048;

    /** @return list<string> */
    public static function requestSegments(string $target): array
    {
        if (strlen($target) > self::MAX_REQUEST_TARGET_BYTES) {
            throw new InvalidArgumentException('The request target is too long.');
        }

        if (preg_match('/[\x00-\x20\x7F]/', $target) === 1) {
            throw new InvalidArgumentException('Request targets must not contain raw spaces or control characters.');
        }

        if (preg_match('/%(?![0-9A-Fa-f]{2})/', $target) === 1) {
            throw new InvalidArgumentException('Malformed percent encoding in request target.');
        }

        if ($target === '*') {
            return [];
        }

        if (
            !str_starts_with($target, '/')
            || str_starts_with($target, '//')
            || str_contains($target, '#')
        ) {
            throw new InvalidArgumentException('Only origin-form request targets are supported.');
        }

        $path = explode('?', $target, 2)[0];

        return self::splitAndDecode($path, true);
    }

    /** @return list<string> */
    public static function routeSegments(string $path): array
    {
        if (
            strlen($path) > self::MAX_ROUTE_BYTES
            || !str_starts_with($path, '/')
            || str_starts_with($path, '//')
            || str_contains($path, '?')
            || str_contains($path, '#')
            || str_contains($path, '%')
        ) {
            throw new InvalidArgumentException('A route path must be an unencoded absolute path without a query or fragment.');
        }

        if (preg_match('//u', $path) !== 1) {
            throw new InvalidArgumentException('A route path must contain valid UTF-8.');
        }

        return self::splitAndDecode($path, false);
    }

    public static function canonicalRoutePattern(string $path): string
    {
        return '/' . implode('/', self::routeSegments($path));
    }

    public static function assertSafeDecodedSegment(string $segment): void
    {
        if ($segment === '' || strlen($segment) > self::MAX_SEGMENT_BYTES) {
            throw new InvalidArgumentException('A path segment is empty or too long.');
        }

        if ($segment === '.' || $segment === '..') {
            throw new InvalidArgumentException('Dot path segments are not allowed.');
        }

        if (str_contains($segment, '/') || str_contains($segment, '\\')) {
            throw new InvalidArgumentException('Encoded path separators are not allowed.');
        }

        if (preg_match('/[\x00-\x1F\x7F]/', $segment) === 1) {
            throw new InvalidArgumentException('Control characters are not allowed in path segments.');
        }

        if (preg_match('//u', $segment) !== 1) {
            throw new InvalidArgumentException('Path segments must contain valid UTF-8.');
        }
    }

    /** @return list<string> */
    private static function splitAndDecode(string $path, bool $decodePercentEscapes): array
    {
        if ($path === '/') {
            return [];
        }

        $trimmed = substr($path, 1);
        if (str_ends_with($trimmed, '/')) {
            $trimmed = substr($trimmed, 0, -1);
        }

        if ($trimmed === '') {
            return [];
        }

        $rawSegments = explode('/', $trimmed);
        $segments = [];

        foreach ($rawSegments as $rawSegment) {
            if ($rawSegment === '') {
                throw new InvalidArgumentException('Repeated path separators are not allowed.');
            }

            if (preg_match('/[\x00-\x20\x7F]/', $rawSegment) === 1) {
                throw new InvalidArgumentException('Request paths must percent-encode spaces and control characters.');
            }

            if (
                $decodePercentEscapes
                && preg_match('/%(?![0-9A-Fa-f]{2})/', $rawSegment) === 1
            ) {
                throw new InvalidArgumentException('Malformed percent encoding in request path.');
            }

            $segment = $decodePercentEscapes ? rawurldecode($rawSegment) : $rawSegment;
            self::assertSafeDecodedSegment($segment);
            $segments[] = $segment;
        }

        return $segments;
    }
}

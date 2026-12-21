<?php

/**
 * This file is part of milpa/http-egress.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 *
 * @license Apache-2.0
 *
 * @link    https://github.com/getmilpa/http-egress
 */

declare(strict_types=1);

namespace Milpa\HttpEgress;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;

/**
 * Resolve a conservative subset of RFC 3986 references, retaining encoded octets.
 *
 * @internal
 */
final class Location
{
    /** Require a single ASCII reference and strip the fragment from the wire URI. */
    public static function resolve(UriInterface $base, ResponseInterface $response): UriInterface
    {
        $value = self::single($response);
        $reference = explode('#', $value, 2)[0];
        $segments = explode('?', $reference, 2);
        $path = $segments[0];
        $query = $segments[1] ?? null;
        $uri = $base->withFragment('');
        if (preg_match('~^(?:([a-z][a-z0-9+.-]*):)?//([^/]*)(.*)$~iD', $path, $parts)) {
            $scheme = $parts[1] === '' ? $base->getScheme() : strtolower($parts[1]);
            $uri = self::authority($uri, $scheme, $parts[2]);
            $path = $parts[3];
        } elseif ($path === '') {
            return $uri->withQuery($query ?? $base->getQuery());
        } elseif ($path[0] !== '/') {
            $path = self::merge($base->getPath(), $path);
        }

        return $uri->withPath(self::removeDots($path))->withQuery($query ?? '');
    }

    /** Obtain the only Location before attempting reference resolution. */
    private static function single(ResponseInterface $response): string
    {
        $fields = $response->getHeader('Location');
        $value = $fields[0] ?? '';
        if (count($fields) !== 1 || $value === '' || strlen($value) > 8192 || self::invalid($value)) {
            throw new EgressException('Invalid redirect location.');
        }

        return $value;
    }

    /** Disallow raw commas as well as repeated fields to reject folded Location lists. */
    private static function invalid(string $value): bool
    {
        $resource = preg_replace('~^(?:[a-z][a-z0-9+.-]*:)?//[^/?#]*~i', '', $value);

        return $resource === null || strpbrk($resource, '[]') !== false
            || substr_count($value, '#') > 1
            || preg_match('/[^a-zA-Z0-9._~!$&\'()*+;=:@%\[\]\/?#-]|%(?![a-fA-F0-9]{2})/', $value) !== 0;
    }

    /** Replace the entire authority. An absent port must never inherit the previous one. */
    private static function authority(UriInterface $base, string $scheme, string $authority): UriInterface
    {
        $pattern = '/\A(\[[0-9a-fA-F.:]+\]|[a-zA-Z0-9.-]+)(?::([1-9][0-9]{0,4}))?\z/';
        if (!in_array($scheme, ['https', 'http'], true) || !preg_match($pattern, $authority, $parts)) {
            throw new EgressException('Invalid redirect authority.');
        }
        $port = isset($parts[2]) ? (int) $parts[2] : null;
        if ($port !== null && $port > 65535) {
            throw new EgressException('Invalid redirect port.');
        }

        return $base->withScheme($scheme)->withHost($parts[1])->withPort($port);
    }

    /** Join a relative path to the base directory, rejecting a scheme in the first segment. */
    private static function merge(string $base, string $path): string
    {
        if (str_contains(explode('/', $path, 2)[0], ':')) {
            throw new EgressException('Invalid relative location.');
        }
        $slash = strrpos($base, '/');

        return ($slash === false ? '/' : substr($base, 0, $slash + 1)) . $path;
    }

    /** Remove literal dot segments from an absolute path while preserving empty segments. */
    private static function removeDots(string $path): string
    {
        if ($path === '') {
            return '';
        }
        $parts = explode('/', substr($path, 1));
        $stack = [];
        foreach ($parts as $part) {
            if ($part === '..') {
                array_pop($stack);
            } elseif ($part !== '.') {
                $stack[] = $part;
            }
        }
        if (in_array(end($parts), ['.', '..'], true)) {
            $stack[] = '';
        }

        return '/' . implode('/', $stack);
    }
}

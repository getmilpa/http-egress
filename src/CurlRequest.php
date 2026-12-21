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

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\UriInterface;

/**
 * Translate a validated exchange to cURL options without reparsing an untrusted authority.
 *
 * @internal
 */
final class CurlRequest
{
    /** @var list<string> Transport-managed fields. This client has no outbound proxy. */
    private const MANAGED = [
        'host', 'connection', 'content-length', 'expect', 'keep-alive', 'proxy-authorization',
        'proxy-connection', 'te', 'trailer', 'transfer-encoding', 'upgrade',
    ];

    /**
     * Generate framing from the actual bytes and preserve the caller's method.
     *
     * @return array<int,mixed>
     */
    public static function options(#[\SensitiveParameter] RequestInterface $request, ResolvedTarget $target): array
    {
        $method = $request->getMethod();
        if (!self::token($method) || in_array(strtoupper($method), ['CONNECT', 'TRACE'], true)) {
            throw new RequestFailure($request);
        }
        $options = [
            CURLOPT_URL => self::url($request, $target),
            CURLOPT_PATH_AS_IS => true,
            CURLOPT_HTTPHEADER => self::fields($request, $target),
        ];
        if ($method === 'HEAD') {
            $options[CURLOPT_NOBODY] = true;
        } else {
            $body = $request->getBody();
            if ($body->isSeekable()) {
                $body->rewind();
            }
            $bytes = $body->getContents();
            if ($bytes !== '' || in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
                $options[CURLOPT_POSTFIELDS] = $bytes;
            }
        }
        $options[CURLOPT_CUSTOMREQUEST] = $method;

        return $options;
    }

    /** Bind the URI to the selected origin. Never send a fragment, user information or a custom target. */
    private static function url(#[\SensitiveParameter] RequestInterface $request, ResolvedTarget $target): string
    {
        $uri = $request->getUri();
        $port = $uri->getPort() ?? ($target->scheme === 'https' ? 443 : 80);
        if (strtolower($uri->getScheme()) !== $target->scheme || $port !== $target->port
            || HostName::normalize($uri->getHost()) !== $target->host || $uri->getUserInfo() !== '') {
            throw new RequestFailure($request);
        }
        return $target->scheme . '://' . $target->authority() . self::resource($uri, $request);
    }

    /** Accept only the origin-form path and query of the validated URI. */
    private static function resource(UriInterface $uri, #[\SensitiveParameter] RequestInterface $request): string
    {
        $path = $uri->getPath();
        $path = $path === '' ? '/' : $path;
        $query = $uri->getQuery();
        if ($path[0] !== '/' || str_contains($path, '?') || preg_match('/[\x00-\x20\x7f#\\\\]/', $path . $query)) {
            throw new RequestFailure($request);
        }

        return $path . ($query === '' ? '' : '?' . $query);
    }

    /**
     * Recreate the authority and remove connection-specific headers.
     *
     * @return list<string>
     */
    private static function fields(#[\SensitiveParameter] RequestInterface $request, ResolvedTarget $target): array
    {
        $fields = ['Host: ' . $target->authority(), 'Expect:'];
        if (!$request->hasHeader('Content-Type')) {
            $fields[] = 'Content-Type:';
        }
        $connection = array_map('trim', explode(',', strtolower($request->getHeaderLine('Connection'))));
        foreach ($request->getHeaders() as $name => $values) {
            $name = (string) $name;
            if (in_array(strtolower($name), [...self::MANAGED, ...$connection], true)) {
                continue;
            }
            if (!self::token($name)) {
                throw new RequestFailure($request);
            }
            foreach ($values as $value) {
                if (preg_match('/[\x00-\x08\x0a-\x1f\x7f]/', $value)) {
                    throw new RequestFailure($request);
                }
                $fields[] = $name . ($value === '' ? ';' : ': ' . $value);
            }
        }

        return $fields;
    }

    /** A field name and an HTTP method both use the token grammar. */
    private static function token(string $value): bool
    {
        return preg_match('/\A[!#$%&\'*+.^_`|~a-zA-Z0-9-]+\z/', $value) === 1;
    }
}

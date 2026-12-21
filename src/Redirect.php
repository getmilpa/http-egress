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
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Apply one redirect, retaining only representation and negotiation fields across origins.
 *
 * @internal
 */
final class Redirect
{
    /** @var list<string> */
    private const FORWARD = ['accept', 'accept-language', 'accept-encoding', 'content-type', 'content-encoding', 'content-language'];

    /** Apply HTTP method semantics before validating the new request. */
    public static function follow(
        #[\SensitiveParameter]
        RequestInterface $request,
        ResponseInterface $response,
        StreamFactoryInterface $streams,
    ): RequestInterface {
        $status = $response->getStatusCode();
        $next = $request->withUri(Location::resolve($request->getUri(), $response));
        $method = $request->getMethod();
        if ($status === 303 || ($method === 'POST' && in_array($status, [301, 302], true))) {
            $next = $next->withMethod($method === 'HEAD' ? 'HEAD' : 'GET')->withBody($streams->createStream());
            return self::dropRepresentation($next);
        }
        $body = $next->getBody();
        if ($body->isSeekable()) {
            $body->rewind();
        } elseif ($body->getSize() !== 0) {
            throw new RequestFailure($request);
        }

        return $next;
    }

    /** Do not forward credentials, cookies, custom fields or the old authority to another origin. */
    public static function acrossOrigins(#[\SensitiveParameter] RequestInterface $request): RequestInterface
    {
        foreach (array_keys($request->getHeaders()) as $name) {
            if (!in_array(strtolower((string) $name), self::FORWARD, true)) {
                $request = $request->withoutHeader((string) $name);
            }
        }

        return $request;
    }

    /** Discard representation metadata, framing and conditional upload fields with the body. */
    private static function dropRepresentation(#[\SensitiveParameter] RequestInterface $request): RequestInterface
    {
        foreach (array_keys($request->getHeaders()) as $name) {
            $field = strtolower((string) $name);
            if (str_starts_with($field, 'content-') || in_array($field, ['expect', 'transfer-encoding', 'trailer', 'digest'], true)) {
                $request = $request->withoutHeader((string) $name);
            }
        }

        return $request;
    }
}

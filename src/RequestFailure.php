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

use Psr\Http\Client\RequestExceptionInterface;
use Psr\Http\Message\RequestInterface;

/** A malformed request or a body which cannot be replayed. */
final class RequestFailure extends EgressException implements RequestExceptionInterface
{
    /** Keep the caller's PSR-7 request available without putting it in the message. */
    public function __construct(#[\SensitiveParameter] private readonly RequestInterface $request)
    {
        parent::__construct('Invalid outbound request.');
    }

    /** Return the request for PSR-18 clients. Do not log request contents. */
    public function getRequest(): RequestInterface
    {
        return $this->request;
    }
}

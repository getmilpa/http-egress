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

use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;

/** The name could not be resolved or the connection failed. */
final class NetworkFailure extends EgressException implements NetworkExceptionInterface
{
    /** Discard resolver and cURL diagnostic text. */
    public function __construct(#[\SensitiveParameter] private readonly RequestInterface $request)
    {
        parent::__construct('Outbound network failure.');
    }

    /** Return the affected request, which can contain confidential data. */
    public function getRequest(): RequestInterface
    {
        return $this->request;
    }
}

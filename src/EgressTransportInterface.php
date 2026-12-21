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

/** Trusted single-hop adapter. Never re-resolve, follow redirects or exceed the body budget. */
interface EgressTransportInterface
{
    /**
     * Connect to the target IP while preserving the original authority for TLS and HTTP.
     *
     * @throws EgressException If the exchange cannot be completed.
     */
    public function send(RequestInterface $request, ResolvedTarget $target, EgressConfig $config): ResponseInterface;
}

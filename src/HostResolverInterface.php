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

/** Provide the full A and AAAA answer set in preferred order. */
interface HostResolverInterface
{
    /**
     * Return unbracketed IP addresses. An empty list indicates resolution failure.
     *
     * @return list<string>
     */
    public function resolve(string $host): array;
}

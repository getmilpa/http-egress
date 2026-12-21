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

/**
 * Deterministic namespace fixture loaded solely by the unit suite.
 *
 * @return list<array<string,string>>|false
 */
function dns_get_record(string $hostname, int $type): array|false
{
    if ($type !== (DNS_A | DNS_AAAA)) {
        throw new \LogicException('Both address families required.');
    }

    return match ($hostname) {
        'dual.test.' => [
            ['type' => 'CNAME', 'target' => 'origin.test'],
            ['type' => 'A', 'ip' => '93.184.216.34'],
            ['type' => 'AAAA', 'ipv6' => '2606:4700:4700::1111'],
        ],
        'broken.test.' => [['type' => 'A']],
        'empty.test.' => false,
        default => throw new \LogicException('Unexpected name.'),
    };
}

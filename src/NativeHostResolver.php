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

/** Resolve an absolute DNS name without allowing local search suffixes. */
final class NativeHostResolver implements HostResolverInterface
{
    /**
     * Query both address families. CNAME records alone cannot authorize a connection.
     *
     * @return list<string>
     */
    public function resolve(string $host): array
    {
        $host = HostName::normalize($host);
        if (@inet_pton($host) !== false) {
            return [$host];
        }
        $records = @dns_get_record($host . '.', DNS_A | DNS_AAAA);
        $addresses = [];
        foreach ($records ?: [] as $record) {
            $field = match ($record['type'] ?? '') {
                'A' => 'ip',
                'AAAA' => 'ipv6',
                default => null,
            };
            if ($field !== null) {
                $addresses[] = $record[$field] ?? '';
            }
        }

        return $addresses;
    }
}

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
 * Conservative special-use exclusions over packed addresses. A global prefix
 * is an admission criterion. Actual routing depends on the network.
 */
final class IpPolicy
{
    /** @var list<array{int, list<int>}> Prefix length and the significant IPv4 octets. */
    private const V4 = [
        [8, [0]],
        [8, [10]],
        [10, [100, 64]],
        [8, [127]],
        [16, [169, 254]],
        [12, [172, 16]],
        [24, [192, 0, 0]],
        [24, [192, 0, 2]],
        [24, [192, 88, 99]],
        [16, [192, 168]],
        [15, [198, 18]],
        [24, [198, 51, 100]],
        [24, [203, 0, 113]],
        [4, [224]],
        [4, [240]],
    ];

    /** @var array<string,int> IETF protocol assignments, documentation and 6to4. */
    private const V6 = [
        '2001::' => 23,
        '2001:db8::' => 32,
        '2002::' => 16,
        '3fff::' => 20,
    ];

    /** Check a single unbracketed A or AAAA answer. */
    public static function allows(string $ip): bool
    {
        if (preg_match('/[^a-fA-F0-9:.]/', $ip)) {
            return false;
        }
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return false;
        }
        if (strlen($packed) === 4) {
            return inet_ntop($packed) === $ip && self::unicastV4($packed);
        }
        foreach (['::ffff:0:0', '::ffff:0:0:0', '64:ff9b::'] as $prefix) {
            if (self::matches($packed, (string) inet_pton($prefix), 96)) {
                return self::unicastV4(substr($packed, -4));
            }
        }

        return self::unicastV6($packed);
    }

    /** Match only significant octets, including partial final bytes. */
    private static function unicastV4(string $packed): bool
    {
        foreach (self::V4 as [$bits, $octets]) {
            if (self::matches($packed, pack('C*', ...$octets), $bits)) {
                return false;
            }
        }

        return true;
    }

    /** Require a global native prefix and exclude special-purpose allocations within it. */
    private static function unicastV6(string $packed): bool
    {
        if (!self::matches($packed, (string) inet_pton('2000::'), 3)) {
            return false;
        }
        foreach (self::V6 as $network => $bits) {
            if (self::matches($packed, (string) inet_pton($network), $bits)) {
                return false;
            }
        }

        return true;
    }

    /** Compare whole bytes and then any remaining high bits, without machine-sized integers. */
    private static function matches(string $packed, string $prefix, int $bits): bool
    {
        $bytes = intdiv($bits, 8);
        if (strncmp($packed, $prefix, $bytes) !== 0) {
            return false;
        }
        $part = $bits % 8;
        $mask = 0xff << (8 - $part);

        return $part === 0 || ((ord($packed[$bytes]) ^ ord($prefix[$bytes])) & $mask) === 0;
    }
}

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

namespace Milpa\HttpEgress\Tests;

/** Generate first, interior and last addresses from synthetic network numbers. */
final class Ipv4Fixtures
{
    /**
     * Derive decimal fixtures arithmetically, independently of the packed-byte classifier.
     *
     * @return iterable<string,string>
     */
    public static function reserved(): iterable
    {
        $networks = [
            'unspecified' => ['0', 8],
            'private A' => ['10', 8, 1],
            'shared' => ['100.64', 10, 1],
            'loopback' => ['127', 8, 1],
            'link local' => ['169.254', 16, 169 * 256 + 254],
            'private B' => ['172.16', 12, 1],
            'protocols' => ['192', 24],
            'documentation A' => ['192.0.2', 24],
            'relay' => ['192.88.99', 24],
            'private C' => ['192.168', 16, 257],
            'benchmark' => ['198.18', 15],
            'documentation B' => ['198.51.100', 24],
            'documentation C' => ['203.0.113', 24],
            'multicast' => ['224', 4],
            'reserved' => ['240', 4],
        ];
        foreach ($networks as $label => $entry) {
            [$prefix, $bits] = $entry;
            $octets = array_pad(explode('.', $prefix), 4, '0');
            $base = ip2long(implode('.', $octets));
            if ($base === false) {
                throw new \LogicException('Invalid fixture network.');
            }
            yield $label . ' first' => self::address($base);
            if (isset($entry[2])) {
                yield $label . ' inside' => self::address($base + $entry[2]);
            }
            yield $label . ' last' => self::address($base + (1 << (32 - $bits)) - 1);
        }
    }

    /** Render the four octets of a network or endpoint as dotted decimal. */
    private static function address(int $number): string
    {
        $octets = [];
        foreach ([24, 16, 8, 0] as $shift) {
            $octets[] = ($number >> $shift) & 255;
        }

        return implode('.', $octets);
    }
}

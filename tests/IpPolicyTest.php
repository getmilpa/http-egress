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

use Milpa\HttpEgress\IpPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Test both sides of binary boundaries, independently of name resolution. */
final class IpPolicyTest extends TestCase
{
    /** The policy must apply identically to a native and embedded IPv4 address. */
    #[DataProvider('ipv4')]
    public function testEmbeddedAddressesUseTheSamePolicy(string $address, bool $allow): void
    {
        foreach (['', '::ffff:', '::ffff:0:', '64:ff9b::'] as $prefix) {
            self::assertSame($allow, IpPolicy::allows($prefix . $address), $prefix . $address);
        }
    }

    /**
     * First and last excluded addresses, neighbours and ordinary routes.
     *
     * @return iterable<string, array{string,bool}>
     */
    public static function ipv4(): iterable
    {
        foreach (Ipv4Fixtures::reserved() as $case => $ip) {
            yield $case => [$ip, false];
        }
        foreach ([
            '1.0.0.0', '8.8.8.8', '9.255.255.255', '11.0.0.0', '93.184.216.34', '100.63.255.255',
            '100.128.0.0', '126.255.255.255', '128.0.0.0', '169.253.255.255', '169.255.0.0', '172.15.255.255',
            '172.32.0.0', '192.0.1.255', '192.0.3.0', '192.88.98.255', '192.88.100.0', '192.167.255.255',
            '192.169.0.0', '198.17.255.255', '198.20.0.0', '198.51.99.255', '198.51.101.0', '203.0.112.255',
            '203.0.114.0', '223.255.255.255',
        ] as $ip) {
            yield $ip => [$ip, true];
        }
    }

    /** Reject malformed, scoped and reserved addresses. */
    #[DataProvider('other')]
    public function testBinaryPolicy(string $input, bool $expected): void
    {
        self::assertSame($expected, IpPolicy::allows($input));
    }

    /**
     * Raw addresses are unbracketed and cannot carry a scope identifier.
     *
     * @return iterable<array{string,bool}>
     */
    public static function other(): iterable
    {
        foreach (['', ' ', "1.2.3.4\0", 'example.com', '0177.0.0.1', '0x7f000001', '2130706433',
            '127.1', '01.1.1.1', '[2606:4700::1]', '2606:4700::1%eth0', '::', '::1', '::8.8.8.8',
            '::ffff:7f00:1', '::ffff:0:a9fe:a9fe', '64:ff9b:1::808:808', '100::1', '1fff:ffff::1',
            '2001::1', '2001:2::1', '2001:10::1', '2001:20::1', '2001:1ff::1', '2001:db8::1',
            '2002::1', '3fff::1', '3fff:fff::1', '4000::', 'fc00::1', 'fd00::1', 'fe80::1', 'ff00::1'] as $ip) {
            yield [$ip, false];
        }
        foreach (['2000::', '2001:200::', '2001:db7::1', '2001:db9::1', '2003::', '2606:4700:4700::1111',
            '2A00:1450::1', '3fff:1000::1', '3fff:ffff::', '::ffff:808:808', '64:ff9b::808:808'] as $ip) {
            yield [$ip, true];
        }
    }
}

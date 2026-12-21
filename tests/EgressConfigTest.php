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

use Milpa\HttpEgress\EgressConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Configuration must fail before opening a connection or consulting DNS. */
final class EgressConfigTest extends TestCase
{
    /** Mutating a referenced scalar after validation cannot widen a policy. */
    public function testInputReferencesCannotAlterPolicy(): void
    {
        $scheme = 'https';
        $port = 443;
        $host = 'safe.example';
        $config = new EgressConfig([&$scheme], [&$port], [&$host]);
        $scheme = 'file';
        $port = 21;
        $host = 'other.example';
        self::assertFalse($config->permitsPort('file', 21));
        self::assertTrue($config->permitsPort('https', 443));
        self::assertFalse($config->permitsHost('other.example'));
    }

    /** The default has no follow budget or plaintext route. */
    public function testDefaults(): void
    {
        $c = new EgressConfig();
        self::assertTrue($c->permitsPort('https', 443));
        self::assertFalse($c->permitsPort('https', 80));
        self::assertFalse($c->permitsPort('http', 80));
        self::assertTrue($c->permitsHost('service.example'));
        self::assertTrue($c->verifyTls);
        self::assertSame([0, 5, 15, 1048576], [$c->maxRedirects, $c->connectTimeoutSeconds, $c->timeoutSeconds, $c->maxResponseBytes]);
    }

    /** Canonicalization, label boundaries and scheme-specific ports. */
    public function testOptIn(): void
    {
        $c = new EgressConfig(['http', 'https'], allowedHosts: ['ExAmPle.COM.', '.Assets.EXAMPLE.com', '[2606:4700::1]']);
        self::assertTrue($c->permitsPort('http', 80));
        self::assertFalse($c->permitsPort('http', 443));
        self::assertTrue($c->permitsHost('example.com'));
        self::assertTrue($c->permitsHost('img.eu.assets.example.com'));
        self::assertTrue($c->permitsHost('2606:4700::1'));
        foreach (['a.example.com', 'assets.example.com', 'xassets.example.com', 'example.com.invalid'] as $name) {
            self::assertFalse($c->permitsHost($name));
        }
        $custom = new EgressConfig(['http'], [1, 65535], [], 5, 300, 300, 16777216, false);
        self::assertTrue($custom->permitsPort('http', 65535));
        self::assertFalse($custom->permitsPort('http', 80));
        self::assertTrue($custom->permitsHost('new.example'));
    }

    /** A malformed list must never fall back to an empty list. */
    #[DataProvider('badRules')]
    public function testInvalidConfiguration(mixed $schemes, mixed $ports, mixed $hosts): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new EgressConfig($schemes, $ports, $hosts);
    }

    /**
     * Include ambiguous numeric forms and malformed DNS labels.
     *
     * @return iterable<array{array<mixed>,array<mixed>|null,array<mixed>|null}>
     */
    public static function badRules(): iterable
    {
        foreach ([[], ['https', 'https'], ['file'], ['HTTP'], [1 => 'https']] as $schemes) {
            yield [$schemes, null, null];
        }
        foreach ([[], [0], [65536], ['443'], [true], [1, 1], [2 => 80], range(1, 65)] as $ports) {
            yield [['https'], $ports, null];
        }
        foreach ([['a' => 'a.example'], [false], array_fill(0, 129, 'site.example')] as $hosts) {
            yield [['https'], null, $hosts];
        }
        foreach (['', '*', 'a..com', '*.example.com', '.com', '.8.8.8.8', 'host', 'host.local', 'x.internal',
            'example.com..', 'a.example:80', '[::1%eth0]', '[1.1.1.1]', 'ü.example', 'host name.test', "a.example\n",
            'a.0x45', '0x7f000001', '12345', '127.000.0.1', '-a.example', 'x-.example', 'xn--a.example',
            str_repeat('a', 64) . '.example', str_repeat('a.', 126) . 'ab'] as $host) {
            yield [['https'], null, [$host]];
        }
        yield [['https'], null, ['EXAMPLE.com.', 'example.com']];
    }

    /** Validate every timeout, redirect, TLS and byte boundary. */
    #[DataProvider('budgets')]
    public function testOutOfRange(int $hops, int $connect, int $total, int $bytes, bool $verify): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new EgressConfig(['https'], null, null, $hops, $connect, $total, $bytes, $verify);
    }

    /**
     * One invalid option per case.
     *
     * @return list<array{int,int,int,int,bool}>
     */
    public static function budgets(): array
    {
        return [
            [-1, 1, 2, 1, true], [6, 1, 2, 1, true], [0, 0, 2, 1, true], [0, 5, 4, 1, true],
            [0, 1, 301, 1, true], [0, 1, 2, 0, true], [0, 1, 2, 16777217, true], [0, 1, 2, 1, false],
        ];
    }

    /** Accept international ASCII labels only if the runtime can validate them. */
    public function testIdna(): void
    {
        if (!function_exists('idn_to_ascii')) {
            $this->expectException(\InvalidArgumentException::class);
        }
        $cfg = new EgressConfig(allowedHosts: ['xn--bcher-kva.example']);
        self::assertTrue($cfg->permitsHost('xn--bcher-kva.example'));
    }
}

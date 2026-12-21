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
use Milpa\HttpEgress\EgressException;
use Milpa\HttpEgress\NativeHostResolver;
use Milpa\HttpEgress\NetworkFailure;
use Milpa\HttpEgress\RequestFailure;
use Milpa\HttpEgress\ResolvedTarget;
use Nyholm\Psr7\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Client\RequestExceptionInterface;

/** Exercise the validation boundary independently of the HTTP adapter. */
final class ResolvedTargetTest extends TestCase
{
    /** Test all answers even when the first address would be usable. */
    public function testMixedDnsCannotYieldATarget(): void
    {
        $exchange = new Exchange();
        $exchange->answers[] = ['93.184.216.34', '10.0.0.17'];
        $request = new Request('GET', 'https://public.test/');
        try {
            ResolvedTarget::select($request, new EgressConfig(), $exchange);
            self::fail('The mixed answer was accepted.');
        } catch (EgressException $e) {
            self::assertInstanceOf(ClientExceptionInterface::class, $e);
            self::assertSame('Address not permitted.', $e->getMessage());
            self::assertNull($e->getPrevious());
        }
        self::assertSame(['public.test'], $exchange->lookups);
    }

    /** Never disclose resolver diagnostics, including in the exception chain. */
    public function testResolutionFailuresPreserveTheRequestOnly(): void
    {
        $exchange = new Exchange();
        $exchange->answers = [[], new \UnexpectedValueException('10.0.0.9')];
        $request = new Request('GET', 'https://empty.test');
        foreach ([1, 2] as $count) {
            try {
                ResolvedTarget::select($request, new EgressConfig(), $exchange);
                self::fail('An empty or failed lookup was accepted.');
            } catch (NetworkFailure $error) {
                self::assertInstanceOf(NetworkExceptionInterface::class, $error);
                self::assertSame($request, $error->getRequest());
                self::assertSame('Outbound network failure.', $error->getMessage());
                self::assertNull($error->getPrevious());
                self::assertCount($count, $exchange->lookups);
            }
        }
    }

    /** Bad syntax fails at the PSR-18 request boundary. */
    public function testInvalidNameDoesNotReachDns(): void
    {
        $request = new Request('GET', 'https://010.0.0.1');
        $exchange = new Exchange();
        try {
            ResolvedTarget::select($request, new EgressConfig(), $exchange);
            self::fail('Noncanonical literal.');
        } catch (RequestFailure $error) {
            self::assertInstanceOf(RequestExceptionInterface::class, $error);
            self::assertSame($request, $error->getRequest());
            self::assertSame([], $exchange->lookups);
        }
    }

    /** A literal bypasses DNS, retains brackets on the wire and must match the IP. */
    public function testLiteralAuthority(): void
    {
        $exchange = new Exchange();
        $literal = '2606:4700:4700::1111';
        $request = new Request('HEAD', 'https://[' . $literal . ']:8443/');
        $target = ResolvedTarget::select($request, new EgressConfig(allowedPorts: [8443]), $exchange);
        self::assertSame([], $exchange->lookups);
        self::assertSame($literal, $target->ip);
        self::assertSame('[' . $literal . ']:8443', $target->authority());
        self::assertSame([$literal], (new NativeHostResolver())->resolve($literal));
        $this->expectException(\InvalidArgumentException::class);
        new ResolvedTarget('https', $literal, 8443, '8.8.8.8');
    }

    /** A malformed connection tuple must never reach a transport. */
    #[DataProvider('badTuples')]
    public function testTupleSyntax(string $scheme, int $port, string $ip): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new ResolvedTarget($scheme, 'a.test', $port, $ip);
    }

    /**
     * Invalid protocol, port and literal address.
     *
     * @return iterable<array{string,int,string}>
     */
    public static function badTuples(): iterable
    {
        yield ['ftp', 443, '8.8.8.8'];
        yield ['https', 65536, '8.8.8.8'];
        yield ['https', 0, '8.8.8.8'];
        yield ['https', 443, 'not-an-ip'];
    }

    /** Verify absolute name, record types, alias handling and unavailable DNS. */
    public function testNativeRecords(): void
    {
        require_once __DIR__ . '/records.php';
        $dns = new NativeHostResolver();
        self::assertSame(['93.184.216.34', '2606:4700:4700::1111'], $dns->resolve('DUAL.test.'));
        self::assertSame([], $dns->resolve('empty.test'));
        self::assertSame([''], $dns->resolve('broken.test'));
    }
}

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
use Milpa\HttpEgress\NetworkFailure;
use Milpa\HttpEgress\RequestFailure;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Request;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\StreamInterface;

/** Observe request admission and the PSR-18 error contract through the public entry point. */
final class EgressClientTest extends ClientCase
{
    /** Denied destinations cannot reach a transport or leak the offending value in diagnostics. */
    #[DataProvider('denied')]
    public function testDeniedBeforeDnsAndTransport(string $uri): void
    {
        $error = $this->rejected(new Request('GET', $uri), new EgressConfig(), 0);
        self::assertSame([], $this->exchange->lookups);
        self::assertContains($error->getMessage(), [
            'Destination not permitted.', 'Invalid outbound request.', 'Address not permitted.',
        ]);
    }

    /**
     * Cover all the required loopback, metadata, private and numeric forms.
     *
     * @return iterable<string,array{string}>
     */
    public static function denied(): iterable
    {
        yield 'plaintext' => ['http://a.test/'];
        yield 'scheme' => ['file://a.test/data'];
        yield 'userinfo' => ['https://test:marker@a.test/'];
        yield 'port' => ['https://a.test:80/'];
        yield 'relative' => ['/document'];
        foreach (Ipv4Fixtures::reserved() as $name => $address) {
            yield $name => ['https://' . $address . '/'];
        }
        foreach (['[::1]', '[fc00::1]', '[fe80::1]', '[::ffff:127.0.0.1]', '[::ffff:169.254.169.254]',
            '[64:ff9b::7f00:1]', '0x7f000001', '0177.0.0.1', '2130706433', '127.1', '[fe80::1%eth0]',
            'bad name.test', 'é.test', 'a..test', 'xn--a.test'] as $host) {
            yield $host => ['https://' . $host . '/'];
        }
    }

    /** A configured host list is decisive even for an otherwise usable destination. */
    public function testAllowlistRejectsBeforeLookup(): void
    {
        $policy = new EgressConfig(allowedHosts: ['.a.test']);
        $failure = $this->rejected($this->sample(), $policy, 0);
        self::assertSame('Host not permitted.', $failure->getMessage());
        self::assertSame([], $this->exchange->lookups);
    }

    /** All answers must pass, regardless of their position or family. */
    #[DataProvider('answers')]
    public function testNoConnectionForDisallowedDns(string $first, string $last): void
    {
        $this->exchange->answers[] = [$first, $last];
        $failure = $this->rejected($this->sample(), new EgressConfig(), 0);
        self::assertSame('Address not permitted.', $failure->getMessage());
        self::assertSame(['a.test'], $this->exchange->lookups);
    }

    /**
     * Include a malformed resolver result and a mixed result in both orders.
     *
     * @return iterable<array{string,string}>
     */
    public static function answers(): iterable
    {
        yield ['93.184.216.34', '10.0.0.17'];
        yield ['::1', '8.8.8.8'];
        yield ['8.8.8.8', 'not-an-address'];
    }

    /** The transport sees the validated authority and precisely the first accepted address. */
    public function testPinAndHttpErrors(): void
    {
        $this->exchange->answers[] = ['2606:4700:4700::1111', '93.184.216.34'];
        $this->exchange->responses[] = $response = new Response(503, [], 'retry');
        $input = new Request('GET', 'https://A.test.:8443/', ['Host' => 'unused.test']);
        $client = $this->client(new EgressConfig(allowedPorts: [8443], allowedHosts: ['a.test']));
        self::assertInstanceOf(ClientInterface::class, $client);
        self::assertSame($response, $client->sendRequest($input));
        self::assertSame(['a.test'], $this->exchange->lookups);
        $target = $this->exchange->targets[0];
        self::assertSame('2606:4700:4700::1111', $target->ip);
        self::assertSame('a.test:8443', $this->exchange->requests[0]->getHeaderLine('Host'));
        self::assertSame('unused.test', $input->getHeaderLine('Host'));
    }

    /** A custom port must supply a bounded response with a verifiable size. */
    public function testAdapterBudget(): void
    {
        $policy = new EgressConfig(maxResponseBytes: 2);
        $stream = $this->createStub(StreamInterface::class);
        $stream->method('getSize')->willReturn(null);
        $this->exchange->responses = [new Response(200, [], '12'), new Response(200, [], '123'), new Response(200, [], $stream)];
        self::assertSame('12', (string) $this->client($policy)->sendRequest($this->sample())->getBody());
        $this->rejected($this->sample(), $policy, 2);
        $this->rejected($this->sample(), $policy, 3);
    }

    /** Sanitize arbitrary adapter faults and PSR-18 exceptions carrying other requests. */
    public function testAdapterFailure(): void
    {
        $policy = new EgressConfig();
        $this->exchange->responses = [new \Error('10.0.0.1'), new NetworkFailure($this->sample())];
        $first = $this->rejected($this->sample(), $policy, 1);
        self::assertSame('Outbound exchange failed.', $first->getMessage());
        self::assertSame('Inconsistent transport failure.', $this->rejected($this->sample(), $policy, 2)->getMessage());
    }

    /** Convert a broken PSR-7 object into a PSR-18 exception. */
    public function testMalformedMessage(): void
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getUri')->willThrowException(new \InvalidArgumentException('private text'));
        self::assertInstanceOf(RequestFailure::class, $this->rejected($request, new EgressConfig(), 0));
    }

    /** The optional factory binds a callable without triggering an exchange. */
    public function testFactory(): void
    {
        $build = require __DIR__ . '/../config/client.php';
        $factory = new Psr17Factory();
        $send = $build($factory, $factory, resolver: $this->exchange, transport: $this->exchange);
        self::assertSame([], $this->exchange->lookups);
        self::assertSame([], $this->exchange->targets);
        self::assertSame(204, $send($this->sample())->getStatusCode());
        $send($this->sample('PUT'));
        self::assertSame('PUT', $this->exchange->requests[1]->getMethod());
        self::assertCount(2, $this->exchange->targets);
    }
}

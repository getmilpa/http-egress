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

use Milpa\HttpEgress\CurlEgressTransport;
use Milpa\HttpEgress\CurlResponse;
use Milpa\HttpEgress\EgressClient;
use Milpa\HttpEgress\EgressConfig;
use Milpa\HttpEgress\EgressException;
use Milpa\HttpEgress\RequestFailure;
use Milpa\HttpEgress\ResolvedTarget;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\UriInterface;

/** Exceptional PSR messages and interim HTTP blocks, with no network connection. */
final class CurlProtocolTest extends TestCase
{
    /** An unsupported method is a PSR-18 request error even through the default adapter. */
    public function testMethodRejectedByAdapter(): void
    {
        $factory = new Psr17Factory();
        $client = new EgressClient(new EgressConfig(), $factory, $factory, new Exchange());
        $this->expectException(RequestFailure::class);
        $client->sendRequest(new Request('CONNECT', 'https://a.test/'));
    }

    /** No line breaks, invalid tokens or absolute request targets reach cURL. */
    #[DataProvider('badFields')]
    public function testInvalidMessage(string $path, string $field, string $value): void
    {
        $uri = $this->createStub(UriInterface::class);
        $uri->method('getHost')->willReturn('a.test');
        $uri->method('getScheme')->willReturn('https');
        $uri->method('getPath')->willReturn($path);
        $request = $this->createStub(RequestInterface::class);
        $request->method('getUri')->willReturn($uri);
        $request->method('getMethod')->willReturn('GET');
        $request->method('getHeaders')->willReturn([$field => [$value]]);
        $this->invalid($request);
    }

    /**
     * Include both control characters and a relative path from a malformed PSR-7 implementation.
     *
     * @return iterable<array{string,string,string}>
     */
    public static function badFields(): iterable
    {
        yield ['relative', 'X-Field', 'v'];
        yield ["/path\n", 'X-Field', 'v'];
        yield ['/', 'bad name', 'v'];
        yield ['/', 'X-Field', "a\r\nb"];
    }

    /** A failing stream or message cannot expose its diagnostic text. */
    public function testThrowingRequest(): void
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getMethod')->willThrowException(new \RuntimeException('details'));
        $this->invalid($request);
    }

    /** Keep only the final field block and ignore trailers and interim redirects. */
    public function testInterimResponse(): void
    {
        $sink = new CurlResponse(4);
        $handle = $this->handle();
        foreach (['HTTP/1.1 103 Early Hints', 'Location: /early', '', 'HTTP/1.1 200 OK',
            'X-Final: yes', 'Transfer-Encoding: chunked', '', 'Location: /trailer'] as $line) {
            self::assertSame(strlen($line) + 2, $sink->header($handle, $line . "\r\n"));
        }
        self::assertSame(4, $sink->write($handle, 'abcd'));
        $factory = new Psr17Factory();
        $reply = $sink->finish(true, new Request('GET', 'https://a.test/'), $factory, $factory);
        self::assertSame(['X-Final' => ['yes']], $reply->getHeaders());
        self::assertSame('abcd', (string) $reply->getBody());
    }

    /** An extra chunk aborts even when the individual chunks would fit. */
    public function testCumulativeLimit(): void
    {
        $handle = $this->handle();
        $sink = new CurlResponse(3);
        self::assertSame(2, $sink->write($handle, 'ab'));
        self::assertSame(0, $sink->write($handle, 'cd'));
        self::assertSame(0, (new CurlResponse(1))->header($handle, "invalid field\r\n"));
        self::assertSame(0, (new CurlResponse(1))->header($handle, "HTTP/1.1 101 Upgrade\r\n"));
    }

    /** A successful transfer alone is insufficient without a final status. */
    public function testMissingFinalBlock(): void
    {
        $factory = new Psr17Factory();
        $this->expectException(EgressException::class);
        $this->expectExceptionMessage('Invalid final response.');
        (new CurlResponse(1))->finish(true, new Request('GET', 'https://a.test/'), $factory, $factory);
    }

    /** All malformed messages fail while constructing the options. */
    private function invalid(RequestInterface $request): void
    {
        $factory = new Psr17Factory();
        $transport = new CurlEgressTransport($factory, $factory);
        $target = new ResolvedTarget('https', 'a.test', 443, '127.0.0.1');
        $this->expectException(RequestFailure::class);
        $this->expectExceptionMessage('Invalid outbound request.');
        $transport->send($request, $target, new EgressConfig());
    }

    /** Provide the same callback parameter type as the cURL extension. */
    private function handle(): \CurlHandle
    {
        $handle = curl_init();
        self::assertInstanceOf(\CurlHandle::class, $handle);

        return $handle;
    }
}

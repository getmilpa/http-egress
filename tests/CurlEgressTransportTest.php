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
use Milpa\HttpEgress\EgressClient;
use Milpa\HttpEgress\EgressConfig;
use Milpa\HttpEgress\EgressException;
use Milpa\HttpEgress\NetworkFailure;
use Milpa\HttpEgress\RequestFailure;
use Milpa\HttpEgress\ResolvedTarget;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Request;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

/** Exercise the raw adapter against a disposable server. Client admission remains unchanged. */
final class CurlEgressTransportTest extends TestCase
{
    /** @var resource|null */
    private $server = null;

    private ResolvedTarget $target;
    private CurlEgressTransport $transport;

    /** Bind port zero so the server itself owns the port before announcing it. */
    protected function setUp(): void
    {
        $server = proc_open(
            [PHP_BINARY, '-n', '-S', '127.0.0.1:0', __DIR__ . '/router.php'],
            [2 => ['pipe', 'w']],
            $pipes,
            __DIR__,
            ['PHP_INI_SCAN_DIR' => ''],
        );
        if (!is_resource($server)) {
            self::fail('Cannot launch fixture.');
        }
        $this->server = $server;
        stream_set_timeout($pipes[2], 5);
        $banner = (string) fgets($pipes[2]);
        if (!preg_match('/127\.0\.0\.1:(\d+)/', $banner, $parts)) {
            self::fail('Missing server address.');
        }
        $this->target = new ResolvedTarget('http', 'pin.invalid', (int) $parts[1], '127.0.0.1');
        $factory = new Psr17Factory();
        $this->transport = new CurlEgressTransport($factory, $factory);
    }

    /** Stop even a fixture still inside the timeout endpoint. */
    protected function tearDown(): void
    {
        if (is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
    }

    /** Test the selected port without admitting the loopback address via the client. */
    private function policy(int $limit = 4096, int $seconds = 3): EgressConfig
    {
        return new EgressConfig(['http'], [$this->target->port], null, 0, 1, $seconds, $limit);
    }

    /** A reserved name requires the explicit cURL mapping, even with no usable DNS. */
    public function testPinAndWireFields(): void
    {
        $authority = $this->target->authority();
        $request = new Request('POST', 'http://' . $authority . '/a/../b?k=v#private', [
            'Host' => 'ignored.invalid',
            'X-Marker' => 'sample',
            'Proxy-Authorization' => 'sample',
            'Connection' => 'X-Remove',
            'X-Remove' => 'omit',
            'Content-Type' => 'text/plain',
            'Content-Length' => '777',
        ], "x\x00y");
        try {
            $response = $this->transport->send($request, $this->target, $this->policy());
        } catch (NetworkFailure) {
            self::fail('Pinned fixture was not reached.');
        }
        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['one', 'two'], $response->getHeader('X-Reply'));
        self::assertSame([
            'authority' => $authority,
            'method' => 'POST',
            'resource' => '/a/../b?k=v',
            'marker' => 'sample',
            'removed' => '',
            'proxy' => '',
            'length' => '3',
            'body' => "x\x00y",
        ], json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR));
    }

    /** Only the client can schedule a second hop. */
    public function testFollowLocationDisabled(): void
    {
        $response = $this->read('/hop');
        self::assertSame(302, $response->getStatusCode());
        self::assertSame('/end', $response->getHeaderLine('Location'));
        self::assertSame('first', (string) $response->getBody());
    }

    /** The exact byte limit succeeds. One extra byte aborts the transfer. */
    public function testBodyLimit(): void
    {
        self::assertSame('0123456789', (string) $this->read('/limit', 10)->getBody());
        $this->expectException(EgressException::class);
        $this->expectExceptionMessage('Response rejected.');
        $this->read('/limit', 9);
    }

    /** Header accumulation across fields has an independent budget. */
    public function testAggregateFields(): void
    {
        $this->expectException(EgressException::class);
        $this->expectExceptionMessage('Response rejected.');
        $this->read('/fields');
    }

    /** The overall timeout stops an established but idle transfer. */
    public function testTimeout(): void
    {
        $start = hrtime(true);
        try {
            $this->read('/slow', 1024, 1);
            self::fail('The server outlived its budget.');
        } catch (NetworkFailure $e) {
            $seconds = (hrtime(true) - $start) / 1e9;
            self::assertGreaterThan(0.5, $seconds);
            self::assertLessThan(3.5, $seconds);
            self::assertSame('Outbound network failure.', $e->getMessage());
            self::assertSame('/slow', $e->getRequest()->getUri()->getPath());
        }
    }

    /** Numeric requests connect directly. This is deliberately a transport-only test. */
    public function testLiteralAndHead(): void
    {
        $literal = new ResolvedTarget('http', '127.0.0.1', $this->target->port, '127.0.0.1');
        $request = new Request('HEAD', 'http://' . $literal->authority());
        $reply = $this->transport->send($request, $literal, $this->policy());
        self::assertSame(200, $reply->getStatusCode());
        self::assertSame('', (string) $reply->getBody());
        $this->expectException(EgressException::class);
        $this->expectExceptionMessage('Address not permitted.');
        $factory = new Psr17Factory();
        (new EgressClient($this->policy(), $factory, $factory))->sendRequest($request);
    }

    /** A direct caller cannot point a request at a different authority. */
    public function testDifferentAuthority(): void
    {
        $request = new Request('GET', 'http://other.invalid:' . $this->target->port);
        $this->expectException(RequestFailure::class);
        $this->transport->send($request, $this->target, $this->policy());
    }

    /** The transport still checks the configured schemes and ports. */
    public function testSchemeMismatch(): void
    {
        $this->expectException(RequestFailure::class);
        $this->transport->send(new Request('GET', 'http://' . $this->target->authority()), $this->target, new EgressConfig());
    }

    /** Send a single GET to a fixture endpoint. */
    private function read(string $path, int $limit = 1024, int $seconds = 3): ResponseInterface
    {
        $request = new Request('GET', 'http://' . $this->target->authority() . $path);

        return $this->transport->send($request, $this->target, $this->policy($limit, $seconds));
    }
}

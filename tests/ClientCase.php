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

use Milpa\HttpEgress\EgressClient;
use Milpa\HttpEgress\EgressConfig;
use Milpa\HttpEgress\EgressException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Request;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

/** Share deterministic PSR-7 messages and transport observations across scenarios. */
abstract class ClientCase extends TestCase
{
    protected Exchange $exchange;

    /** Give each request sequence a clean recorder. */
    protected function setUp(): void
    {
        $this->exchange = new Exchange();
    }

    /** Exercise the public constructor with a one-hop recorder. */
    protected function client(EgressConfig $policy = new EgressConfig()): EgressClient
    {
        $factory = new Psr17Factory();

        return new EgressClient($policy, $factory, $factory, $this->exchange, $this->exchange);
    }

    /** Only synthetic fields are used in transport assertions. */
    protected function sample(string $method = 'POST'): RequestInterface
    {
        return new Request($method, 'https://a.test/d/e?before', [
            'Authorization' => 'Marker A',
            'Proxy-Authorization' => 'Marker B',
            'Cookie' => 'test=C',
            'X-Key' => 'D',
            'Content-Type' => 'text/plain',
            'Content-Length' => '4',
            'Digest' => 'sample',
            'Accept' => 'application/json',
        ], 'body');
    }

    /** Count deliveries even on an exception. An unexpected success is a test failure. */
    protected function rejected(RequestInterface $request, EgressConfig $policy, int $calls): EgressException
    {
        try {
            $this->client($policy)->sendRequest($request);
            self::fail('Prohibited request completed.');
        } catch (EgressException $failure) {
            self::assertCount($calls, $this->exchange->targets);
            self::assertNull($failure->getPrevious());

            return $failure;
        }
    }
}

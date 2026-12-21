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

use Milpa\HttpEgress\EgressClient;
use Milpa\HttpEgress\EgressConfig;
use Milpa\HttpEgress\EgressTransportInterface;
use Milpa\HttpEgress\HostResolverInterface;
use Milpa\HttpEgress\NativeHostResolver;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Build a reusable sender for code accepting a request callback.
 *
 * @return Closure(RequestInterface): ResponseInterface
 */
return static function (
    ResponseFactoryInterface $responses,
    StreamFactoryInterface $streams,
    EgressConfig $config = new EgressConfig(),
    HostResolverInterface $resolver = new NativeHostResolver(),
    ?EgressTransportInterface $transport = null,
): Closure {
    $client = new EgressClient($config, $responses, $streams, $resolver, $transport);
    return $client->sendRequest(...);
};

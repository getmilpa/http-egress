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

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

/** A PSR-18 client validating every connection, including hops within an origin. */
final readonly class EgressClient implements ClientInterface
{
    /** Single-hop port. Its implementation must honor the selected address. */
    private EgressTransportInterface $transport;

    /** Assemble the client without resolving hosts or opening a connection. */
    public function __construct(
        private EgressConfig $config,
        ResponseFactoryInterface $responses,
        private StreamFactoryInterface $streams,
        private HostResolverInterface $resolver = new NativeHostResolver(),
        ?EgressTransportInterface $transport = null,
    ) {
        $this->transport = $transport ?? new CurlEgressTransport($responses, $streams);
    }

    /**
     * Return all HTTP statuses normally. A zero redirect budget exposes the first response.
     *
     * @throws EgressException On policy, protocol, resolution or transport failure.
     */
    public function sendRequest(#[\SensitiveParameter] RequestInterface $request): ResponseInterface
    {
        $previous = null;
        $budget = $this->config->maxRedirects;
        try {
            while (true) {
                $target = ResolvedTarget::select($request, $this->config, $this->resolver);
                if ($previous !== null && !$target->sameOrigin($previous)) {
                    $request = Redirect::acrossOrigins($request);
                }
                $request = $request->withHeader('Host', $target->authority());
                $response = $this->exchange($request, $target);
                if ($this->config->maxRedirects === 0 || !in_array($response->getStatusCode(), [301, 302, 303, 307, 308], true)) {
                    return $response;
                }
                if ($budget-- === 0) {
                    throw new EgressException('Redirect limit exceeded.');
                }
                $request = Redirect::follow($request, $response, $this->streams);
                $previous = $target;
            }
        } catch (EgressException $error) {
            throw $error;
        } catch (\Throwable) {
            throw new RequestFailure($request);
        }
    }

    /** Prevent an adapter from surfacing unrelated requests or diagnostic data. */
    private function exchange(#[\SensitiveParameter] RequestInterface $request, ResolvedTarget $target): ResponseInterface
    {
        try {
            $response = $this->transport->send($request, $target, $this->config);
        } catch (NetworkFailure|RequestFailure $error) {
            if ($error->getRequest() === $request) {
                throw $error;
            }
            throw new EgressException('Inconsistent transport failure.');
        } catch (\Throwable) {
            throw new EgressException('Outbound exchange failed.');
        }
        $size = $response->getBody()->getSize();
        if ($size === null || $size > $this->config->maxResponseBytes) {
            throw new EgressException('Unconfirmed response size.');
        }

        return $response;
    }
}

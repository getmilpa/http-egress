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

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

/** Single-hop cURL adapter for targets already admitted by EgressClient. */
final readonly class CurlEgressTransport implements EgressTransportInterface
{
    /** Only retain factories. The extension is required at send time. */
    public function __construct(
        private ResponseFactoryInterface $responses,
        private StreamFactoryInterface $streams,
    ) {
    }

    /** Send one request on a fresh handle without sharing connections, cookies or DNS state. */
    public function send(
        #[\SensitiveParameter]
        RequestInterface $request,
        ResolvedTarget $target,
        EgressConfig $config,
    ): ResponseInterface {
        if (!function_exists('curl_init') || !defined('CURLOPT_PROTOCOLS_STR')) {
            throw new EgressException('The default adapter requires ext-curl and libcurl 7.85 or later.');
        }
        if (!$config->permitsPort($target->scheme, $target->port) || ($target->scheme === 'https' && !$config->verifyTls)) {
            throw new RequestFailure($request);
        }
        try {
            $sink = new CurlResponse($config->maxResponseBytes);
            $options = CurlRequest::options($request, $target) + $this->connection($target, $config, $sink);
            $handle = curl_init();
            if ($handle === false || !@curl_setopt_array($handle, $options)) {
                throw new EgressException('Cannot configure HTTP transport.');
            }
            $ok = @curl_exec($handle) === true;

            return $sink->finish($ok, $request, $this->responses, $this->streams);
        } catch (EgressException $failure) {
            throw $failure;
        } catch (\Throwable) {
            throw new RequestFailure($request);
        }
    }

    /**
     * A literal already denotes the selected address. A DNS name keeps its TLS identity.
     *
     * @return array<int,mixed>
     */
    private function connection(ResolvedTarget $target, EgressConfig $config, CurlResponse $sink): array
    {
        $options = [
            CURLOPT_PROTOCOLS_STR => 'http,https',
            CURLOPT_PROXY => '',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => $config->connectTimeoutSeconds,
            CURLOPT_TIMEOUT => $config->timeoutSeconds,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_HTTP_CONTENT_DECODING => false,
            CURLOPT_HEADERFUNCTION => $sink->header(...),
            CURLOPT_WRITEFUNCTION => $sink->write(...),
        ];
        if (@inet_pton($target->host) === false) {
            $address = str_contains($target->ip, ':') ? '[' . $target->ip . ']' : $target->ip;
            $options[CURLOPT_RESOLVE] = [$target->host . ':' . $target->port . ':' . $address];
        }

        return $options;
    }
}

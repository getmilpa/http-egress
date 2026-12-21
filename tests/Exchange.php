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
use Milpa\HttpEgress\EgressTransportInterface;
use Milpa\HttpEgress\HostResolverInterface;
use Milpa\HttpEgress\ResolvedTarget;
use Nyholm\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/** Record every DNS lookup and attempted delivery separately. */
final class Exchange implements EgressTransportInterface, HostResolverInterface
{
    /** @var list<string> */
    public array $lookups = [];

    /** @var list<ResolvedTarget> */
    public array $targets = [];

    /** @var list<RequestInterface> */
    public array $requests = [];

    /** @var list<list<string>|\Throwable> */
    public array $answers = [];

    /** @var list<ResponseInterface|\Throwable> */
    public array $responses = [];

    /** Take the next scripted answer or return the common public address. */
    public function resolve(string $host): array
    {
        $this->lookups[] = $host;
        $answer = array_shift($this->answers) ?? ['93.184.216.34'];
        if ($answer instanceof \Throwable) {
            throw $answer;
        }

        return $answer;
    }

    /** Supply a response without opening a socket. */
    public function send(RequestInterface $request, ResolvedTarget $target, EgressConfig $config): ResponseInterface
    {
        $this->requests[] = $request;
        $this->targets[] = $target;
        $reply = array_shift($this->responses) ?? new Response(204);
        if ($reply instanceof \Throwable) {
            throw $reply;
        }

        return $reply;
    }
}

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

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Receive one exchange. Reject a whole chunk before copying any bytes over budget.
 *
 * @internal
 */
final class CurlResponse
{
    private string $body = '';
    private int $remaining = 65536;
    private int $status = 0;
    private bool $complete = false;
    private bool $failed = false;

    /** @var list<array{string,string}> */
    private array $fields = [];

    /** Store only the body budget, scoped to this single attempt. */
    public function __construct(private readonly int $limit)
    {
    }

    /** libcurl write callback. A short write stops the transfer. */
    public function write(\CurlHandle $handle, #[\SensitiveParameter] string $chunk): int
    {
        $length = strlen($chunk);
        if ($length > $this->limit - strlen($this->body)) {
            $this->failed = true;
            return 0;
        }
        $this->body .= $chunk;

        return $length;
    }

    /** Bound the aggregate headers across interim blocks and discard trailers. */
    public function header(\CurlHandle $handle, #[\SensitiveParameter] string $line): int
    {
        $length = strlen($line);
        $this->remaining -= $length;
        if ($this->remaining < 0 || !$this->accept(rtrim($line, "\r\n"))) {
            $this->failed = true;
            return 0;
        }

        return $length;
    }

    /** Convert a callback abort or malformed final status into a protocol error. */
    public function finish(
        bool $success,
        #[\SensitiveParameter]
        \Psr\Http\Message\RequestInterface $request,
        ResponseFactoryInterface $responses,
        StreamFactoryInterface $streams,
    ): ResponseInterface {
        if ($this->failed) {
            throw new EgressException('Response rejected.');
        }
        if (!$success) {
            throw new NetworkFailure($request);
        }
        if (!$this->complete || $this->status > 599) {
            throw new EgressException('Invalid final response.');
        }
        $response = $responses->createResponse($this->status);
        foreach ($this->fields as [$name, $value]) {
            $response = $response->withAddedHeader($name, $value);
        }

        return $response->withBody($streams->createStream($this->body));
    }

    /** Keep only the final field block. cURL removes transfer framing on receipt. */
    private function accept(#[\SensitiveParameter] string $line): bool
    {
        if ($this->complete) {
            return true;
        }
        if (preg_match('/\AHTTP\/[0-9.]+ ([1-5][0-9]{2})(?: |$)/', $line, $status)) {
            $this->status = (int) $status[1];
            $this->fields = [];
            return $this->status !== 101;
        }
        if ($line === '') {
            $this->complete = $this->status >= 200;
            return true;
        }
        $pair = explode(':', $line, 2);
        if (!isset($pair[1]) || $pair[0] === '' || preg_match('/[\x00-\x20\x7f]/', $pair[0])) {
            return false;
        }
        if (!in_array(strtolower($pair[0]), ['connection', 'transfer-encoding', 'trailer'], true)) {
            $this->fields[] = [$pair[0], trim($pair[1], " \t")];
        }

        return true;
    }
}

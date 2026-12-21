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
use Milpa\HttpEgress\RequestFailure;
use Nyholm\Psr7\Request;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\StreamInterface;

/** Redirect decisions require fresh resolution and an explicit hop budget. */
final class RedirectTest extends ClientCase
{
    /** Default clients expose redirects, including malformed ones. Other codes never trigger a hop. */
    public function testNoImplicitFollow(): void
    {
        $this->exchange->responses = [$first = new Response(302), $later = new Response(304, ['Location' => '/ignored'])];
        self::assertSame($first, $this->client()->sendRequest($this->sample()));
        self::assertSame($later, $this->client(new EgressConfig(maxRedirects: 1))->sendRequest($this->sample()));
        self::assertCount(2, $this->exchange->targets);
    }

    /** Every extra hop beyond the stated budget must fail before another lookup. */
    public function testRedirectLimit(): void
    {
        $this->exchange->responses = array_fill(0, 2, new Response(307, ['Location' => '/loop']));
        $error = $this->rejected($this->sample(), new EgressConfig(maxRedirects: 1), 2);
        self::assertSame('Redirect limit exceeded.', $error->getMessage());
        self::assertSame(['a.test', 'a.test'], $this->exchange->lookups);
    }

    /** Reject bad destinations on a 302, counting the one legitimate first hop. */
    #[DataProvider('forbidden')]
    public function testEveryHopIsChecked(string $location): void
    {
        $this->exchange->responses[] = new Response(302, ['Location' => $location]);
        $this->rejected($this->sample(), new EgressConfig(maxRedirects: 5), 1);
        self::assertSame(['a.test'], $this->exchange->lookups);
    }

    /**
     * Reject disallowed schemes, authorities and malformed relative references.
     *
     * @return iterable<string,array{string}>
     */
    public static function forbidden(): iterable
    {
        $blocked = [
            'local' => 'http://127.0.0.1/',
            'ip' => 'https://127.0.0.1/',
            'userinfo' => '//user@a.test/',
            'implicit user' => 'https://@b.test/',
            'plaintext' => 'http://a.test',
            'port' => '//a.test:80/',
            'protocol' => 'file://a.test/path',
            'scope' => 'https://[fe80::1%25eth0]/',
            'raw bracket' => '//a.test/x[y]',
            'query bracket' => '?x[]=1',
            'fragment bracket' => '/a#b[c]',
        ];
        foreach ($blocked as $label => $value) {
            yield $label => [$value];
        }
        foreach (['', '//', '///a.test', '///', 'https:/bad.test', 'bad:ref', '/a b', '/x%0', 'x\\y',
            '/x#y#z', '//b.test:0', '//b.test:00080', '//b.test:65536', '/x,/y', '//noname', '/<>', '/{}'] as $i => $item) {
            yield 'syntax ' . $i => [$item];
        }
        yield 'size' => ['/' . str_repeat('a', 8192)];
    }

    /** One distinct field is mandatory for every followed redirect. */
    public function testMissingOrDuplicate(): void
    {
        $policy = new EgressConfig(maxRedirects: 2);
        $this->exchange->responses = [new Response(301), new Response(308, ['Location' => ['/a', '/b']])];
        $this->rejected($this->sample(), $policy, 1);
        $this->rejected($this->sample(), $policy, 2);
    }

    /** A second same-origin lookup may now return an excluded address. */
    public function testRecheckSameHost(): void
    {
        $this->exchange->answers = [['93.184.216.34'], ['93.184.216.34', '127.0.0.1']];
        $this->exchange->responses[] = new Response(302, ['Location' => '/again']);
        $this->rejected($this->sample(), new EgressConfig(maxRedirects: 1), 1);
        self::assertSame(['a.test', 'a.test'], $this->exchange->lookups);
    }

    /** Reapply the host list even if the answer would be public. */
    public function testRecheckHostList(): void
    {
        $this->exchange->responses[] = new Response(307, ['Location' => '//b.test/']);
        $this->rejected($this->sample(), new EgressConfig(allowedHosts: ['a.test'], maxRedirects: 1), 1);
        self::assertSame(['a.test'], $this->exchange->lookups);
    }

    /** Each change of effective origin discards all confidential and custom fields. */
    #[DataProvider('otherOrigin')]
    public function testCrossOrigin(string $reference, string $host): void
    {
        $this->exchange->responses[] = new Response(307, ['Location' => $reference]);
        $policy = new EgressConfig(['https', 'http'], [443, 8443], maxRedirects: 1);
        $input = $this->sample();
        $this->client($policy)->sendRequest($input);
        [$first, $second] = $this->exchange->requests;
        foreach (['Authorization', 'Cookie', 'Proxy-Authorization', 'X-Key'] as $field) {
            self::assertTrue($first->hasHeader($field));
            self::assertFalse($second->hasHeader($field), $field . ' crossed origins');
        }
        self::assertSame('application/json', $second->getHeaderLine('Accept'));
        self::assertSame('text/plain', $second->getHeaderLine('Content-Type'));
        self::assertSame('body', (string) $second->getBody());
        self::assertSame($host, $second->getHeaderLine('Host'));
    }

    /**
     * Isolate the three components and test an address literal.
     *
     * @return iterable<string,array{string,string}>
     */
    public static function otherOrigin(): iterable
    {
        yield 'host' => ['//b.test/hop', 'b.test'];
        yield 'port' => ['https://a.test:8443/hop', 'a.test:8443'];
        yield 'scheme' => ['http://a.test:443/hop', 'a.test:443'];
        yield 'literal' => ['https://[2606:4700:4700::1111]/', '[2606:4700:4700::1111]'];
    }

    /** A return to the initial origin cannot restore a discarded credential. */
    public function testNoCredentialResurrection(): void
    {
        $this->exchange->responses = [
            new Response(302, ['Location' => 'https://b.test/']),
            new Response(302, ['Location' => 'https://a.test/']),
        ];
        $this->client(new EgressConfig(maxRedirects: 2))->sendRequest($this->sample());
        self::assertFalse($this->exchange->requests[2]->hasHeader('Authorization'));
        self::assertSame(['a.test', 'b.test', 'a.test'], $this->exchange->lookups);
    }

    /** Same-origin requests keep credentials, including across DNS address changes. */
    #[DataProvider('transitions')]
    public function testMethod(int $status, string $from, string $to, bool $retains): void
    {
        $this->exchange->answers = [['93.184.216.34'], ['93.184.216.35']];
        $this->exchange->responses[] = new Response($status, ['Location' => '//A.test.:443/new']);
        $this->client(new EgressConfig(maxRedirects: 1))->sendRequest($this->sample($from));
        $next = $this->exchange->requests[1];
        self::assertSame('Marker A', $next->getHeaderLine('Authorization'));
        self::assertSame('test=C', $next->getHeaderLine('Cookie'));
        self::assertSame('93.184.216.35', $this->exchange->targets[1]->ip);
        self::assertSame($to, $next->getMethod());
        self::assertSame($retains ? 'body' : '', (string) $next->getBody());
        foreach (['Content-Type', 'Content-Length', 'Digest'] as $header) {
            self::assertSame($retains, $next->hasHeader($header));
        }
    }

    /**
     * Include 303 for HEAD and a non-POST with 302.
     *
     * @return iterable<array{int,string,string,bool}>
     */
    public static function transitions(): iterable
    {
        foreach ([301, 302, 303] as $status) {
            yield [$status, 'POST', 'GET', false];
        }
        yield [302, 'PUT', 'PUT', true];
        yield [303, 'PUT', 'GET', false];
        yield [303, 'HEAD', 'HEAD', false];
        yield [307, 'POST', 'POST', true];
        yield [308, 'PATCH', 'PATCH', true];
    }

    /** Stop before the next exchange when a nonempty stream cannot be replayed. */
    public function testNoReplayOfConsumedStream(): void
    {
        $stream = $this->createStub(StreamInterface::class);
        $stream->method('isSeekable')->willReturn(false);
        $stream->method('getSize')->willReturn(null);
        $this->exchange->responses[] = new Response(308, ['Location' => '/next']);
        $error = $this->rejected($this->sample()->withBody($stream), new EgressConfig(maxRedirects: 1), 1);
        self::assertInstanceOf(RequestFailure::class, $error);
    }

    /** Preserve encoded segments and resolve query, fragment, directory and origin references. */
    #[DataProvider('references')]
    public function testRelativeReference(string $ref, string $absolute): void
    {
        $this->exchange->responses[] = new Response(302, ['Location' => $ref]);
        $this->client(new EgressConfig(maxRedirects: 1))->sendRequest(new Request('GET', 'https://a.test/d/e?old'));
        self::assertSame($absolute, (string) $this->exchange->requests[1]->getUri());
    }

    /**
     * RFC 3986 path resolution against the directory /d/.
     *
     * @return iterable<array{string,string}>
     */
    public static function references(): iterable
    {
        yield ['x%5By%5D', 'https://a.test/d/x%5By%5D'];
        yield ['../x', 'https://a.test/x'];
        yield ['./x/../z?q#frag', 'https://a.test/d/z?q'];
        yield ['?new', 'https://a.test/d/e?new'];
        yield ['#only', 'https://a.test/d/e?old'];
        yield ['?', 'https://a.test/d/e'];
        yield ['.', 'https://a.test/d/'];
        yield ['..', 'https://a.test/'];
        yield ['../../../z', 'https://a.test/z'];
        yield ['/a//b', 'https://a.test/a//b'];
        yield ['g?y/../x', 'https://a.test/d/g?y/../x'];
        yield ['%2e%2e/g', 'https://a.test/d/%2e%2e/g'];
        yield ['//b.test?ok', 'https://b.test?ok'];
        yield ['https://b.test/a/b/../../.', 'https://b.test/'];
    }
}

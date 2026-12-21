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

/** An immutable connection tuple. Constructing a tuple directly does not evaluate destination policy. */
final readonly class ResolvedTarget
{
    /** Unbracketed, lower-case name or literal. */
    public string $host;

    /** Canonical address without scope or port. */
    public string $ip;

    /** Verify syntax for use by a transport. Use EgressClient to enforce admission. */
    public function __construct(public string $scheme, string $host, public int $port, string $ip)
    {
        $this->host = HostName::normalize($host);
        $packed = @inet_pton($ip);
        if ($packed === false || !in_array($scheme, ['https', 'http'], true) || $port < 1 || $port > 65535) {
            throw new \InvalidArgumentException('Invalid connection tuple.');
        }
        if (@inet_pton($this->host) !== false && inet_pton($this->host) !== $packed) {
            throw new \InvalidArgumentException('Literal and address differ.');
        }
        $this->ip = (string) inet_ntop($packed);
    }

    /**
     * Admit the complete answer before selecting a single address.
     *
     * @throws EgressException If any part of the destination cannot be accepted.
     */
    public static function select(
        #[\SensitiveParameter]
        RequestInterface $request,
        EgressConfig $config,
        HostResolverInterface $resolver,
    ): self {
        $uri = $request->getUri();
        $scheme = strtolower($uri->getScheme());
        $port = $uri->getPort() ?? ($scheme === 'https' ? 443 : 80);
        if (!$config->permitsPort($scheme, $port) || $uri->getUserInfo() !== '' || str_contains($uri->getAuthority(), '@')) {
            throw new EgressException('Destination not permitted.');
        }
        try {
            $host = HostName::normalize($uri->getHost());
        } catch (\InvalidArgumentException) {
            throw new RequestFailure($request);
        }
        if (!$config->permitsHost($host)) {
            throw new EgressException('Host not permitted.');
        }
        $answers = @inet_pton($host) === false ? self::lookup($request, $host, $resolver) : [$host];
        return new self($scheme, $host, $port, self::pin($answers, $request));
    }

    /**
     * Validate the runtime result of an injected resolver, including all trailing entries.
     *
     * @param array<mixed> $answers
     */
    private static function pin(#[\SensitiveParameter] array $answers, #[\SensitiveParameter] RequestInterface $request): string
    {
        if ($answers === [] || !array_is_list($answers)) {
            throw new NetworkFailure($request);
        }
        $selected = null;
        foreach ($answers as $ip) {
            if (!is_string($ip) || !IpPolicy::allows($ip)) {
                throw new EgressException('Address not permitted.');
            }
            $selected ??= $ip;
        }

        return $selected;
    }

    /** Render the authority with an explicit port only when it is nonstandard. */
    public function authority(): string
    {
        $host = str_contains($this->host, ':') ? '[' . $this->host . ']' : $this->host;
        $standard = $this->scheme === 'https' ? 443 : 80;

        return $this->port === $standard ? $host : $host . ':' . $this->port;
    }

    /** Compare normalized effective origins, independently of the selected address. */
    public function sameOrigin(self $other): bool
    {
        return $this->scheme === $other->scheme && $this->host === $other->host && $this->port === $other->port;
    }

    /**
     * Treat resolver failure and missing answers as network errors.
     *
     * @return list<string>
     */
    private static function lookup(#[\SensitiveParameter] RequestInterface $request, string $host, HostResolverInterface $resolver): array
    {
        try {
            return $resolver->resolve($host);
        } catch (\Throwable) {
            throw new NetworkFailure($request);
        }
    }
}

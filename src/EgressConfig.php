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

/** Explicit destination policy and per-hop budgets. Construction performs no I/O. */
final readonly class EgressConfig
{
    /** @var list<string> Allowed protocol names, copied by value. */
    private array $allowedSchemes;

    /** @var list<int>|null Explicit TCP ports, or the standard port per scheme. */
    private ?array $allowedPorts;

    /** @var list<string> Exact hosts or proper subdomains, after normalization. */
    private array $allowedHosts;

    /**
     * Keep HTTPS verification mandatory whenever HTTPS is in scope.
     *
     * @param list<string>      $allowedSchemes One or both lower-case HTTP schemes.
     * @param list<int>|null    $allowedPorts   Null selects the standard port for each scheme.
     * @param list<string>|null $allowedHosts   A leading dot requires a child label.
     */
    public function __construct(
        array $allowedSchemes = ['https'],
        ?array $allowedPorts = null,
        ?array $allowedHosts = null,
        public int $maxRedirects = 0,
        public int $connectTimeoutSeconds = 5,
        public int $timeoutSeconds = 15,
        public int $maxResponseBytes = 1048576,
        public bool $verifyTls = true,
    ) {
        if (!in_array($allowedSchemes, [['https'], ['http'], ['http', 'https'], ['https', 'http']], true)) {
            throw new \InvalidArgumentException('Expected HTTP schemes.');
        }
        if (!$verifyTls && in_array('https', $allowedSchemes, true)) {
            throw new \InvalidArgumentException('HTTPS requires certificate and host verification.');
        }
        self::range($maxRedirects, 0, 5);
        self::range($connectTimeoutSeconds, 1, 300);
        self::range($timeoutSeconds, $connectTimeoutSeconds, 300);
        self::range($maxResponseBytes, 1, 16777216);
        if ($allowedPorts !== null) {
            self::ports($allowedPorts);
        }
        $this->allowedSchemes = array_map(static fn (string $scheme): string => $scheme, $allowedSchemes);
        $this->allowedPorts = $allowedPorts === null ? null : array_map(static fn (int $port): int => $port, $allowedPorts);
        $this->allowedHosts = self::hosts($allowedHosts ?? []);
    }

    /** Test the effective port, including an implicit port from PSR-7. */
    public function permitsPort(string $scheme, int $port): bool
    {
        if (!in_array($scheme, $this->allowedSchemes, true)) {
            return false;
        }
        if ($this->allowedPorts !== null) {
            return in_array($port, $this->allowedPorts, true);
        }

        return $port === ($scheme === 'https' ? 443 : 80);
    }

    /** Apply the optional list to a normalized host. IP policy applies independently. */
    public function permitsHost(string $host): bool
    {
        foreach ($this->allowedHosts as $entry) {
            if ($host === $entry || ($entry[0] === '.' && str_ends_with($host, $entry))) {
                return true;
            }
        }

        return $this->allowedHosts === [];
    }

    /** Check inclusive configuration bounds. */
    private static function range(int $value, int $low, int $high): void
    {
        if ($value < $low || $value > $high) {
            throw new \InvalidArgumentException('Configuration value out of bounds.');
        }
    }

    /**
     * Validate a finite, nonempty list of unique TCP ports.
     *
     * @param array<mixed> $values
     */
    private static function ports(array $values): void
    {
        self::range(count($values), 1, 64);
        $seen = [];
        foreach ($values as $port) {
            if (!is_int($port) || !array_is_list($values) || isset($seen[$port])) {
                throw new \InvalidArgumentException('Expected distinct integer ports.');
            }
            self::range($port, 1, 65535);
            $seen[$port] = true;
        }
    }

    /**
     * Preserve the suffix marker and exclude suffix matches on literal addresses.
     *
     * @param array<mixed> $values
     *
     * @return list<string>
     */
    private static function hosts(array $values): array
    {
        if (!array_is_list($values) || count($values) > 128) {
            throw new \InvalidArgumentException('Invalid host list.');
        }
        $result = [];
        foreach ($values as $entry) {
            if (!is_string($entry)) {
                throw new \InvalidArgumentException('Expected a host name.');
            }
            $suffix = str_starts_with($entry, '.');
            $host = HostName::normalize($suffix ? substr($entry, 1) : $entry);
            if ($suffix && @inet_pton($host) !== false) {
                throw new \InvalidArgumentException('Address suffixes are not permitted.');
            }
            $rule = $suffix ? '.' . $host : $host;
            if (in_array($rule, $result, true)) {
                throw new \InvalidArgumentException('Duplicate host rule.');
            }
            $result[] = $rule;
        }

        return $result;
    }
}

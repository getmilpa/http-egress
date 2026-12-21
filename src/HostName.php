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

/**
 * Normal form shared by the allowlist, the resolver, the Host field and the connection URL.
 *
 * @internal
 */
final class HostName
{
    /** Reject ambiguous authority syntax before any resolver sees it. */
    public static function normalize(string $value): string
    {
        if (!preg_match('/\A[\x21-\x7e]{1,254}\z/', $value)) {
            throw new \InvalidArgumentException('Invalid host.');
        }
        $host = strtolower($value);
        if (str_contains($host, ':')) {
            return self::ipv6($host);
        }
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            return $host;
        }

        return self::dns($host);
    }

    /** Keep brackets on the wire only, and reject zone identifiers and IPvFuture. */
    private static function ipv6(string $host): string
    {
        if ($host[0] === '[' && str_ends_with($host, ']')) {
            $host = substr($host, 1, -1);
        }
        $packed = @inet_pton($host);
        if ($packed === false || strlen($packed) !== 16) {
            throw new \InvalidArgumentException('Invalid IPv6 host.');
        }

        return (string) inet_ntop($packed);
    }

    /** Normalize a single root dot. Never accept numeric shorthand as a DNS name. */
    private static function dns(string $host): string
    {
        if (str_ends_with($host, '.')) {
            $host = substr($host, 0, -1);
        }
        $label = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';
        if (strlen($host) > 253 || preg_match('/\A' . $label . '(?:\.' . $label . ')+\z/', $host) !== 1) {
            throw new \InvalidArgumentException('Invalid DNS name.');
        }
        if (preg_match('/\.(?:[0-9]+|0x[a-f0-9]+|localhost|local|internal|onion|arpa)\z/', $host)) {
            throw new \InvalidArgumentException('Local or ambiguous name.');
        }
        if (preg_match('/(?:^|\.)xn--/', $host)) {
            self::idna($host);
        }

        return $host;
    }

    /** International names require an exact, validated ASCII round trip. */
    private static function idna(string $host): void
    {
        if (!function_exists('idn_to_ascii')) {
            throw new \InvalidArgumentException('IDNA support required.');
        }
        $flags = IDNA_USE_STD3_RULES | IDNA_CHECK_BIDI | IDNA_CHECK_CONTEXTJ | IDNA_NONTRANSITIONAL_TO_ASCII;
        if (idn_to_ascii($host, $flags, INTL_IDNA_VARIANT_UTS46) !== $host) {
            throw new \InvalidArgumentException('Invalid IDNA name.');
        }
    }
}

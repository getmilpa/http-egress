<p align="center">
  <a href="https://github.com/getmilpa">
    <picture>
      <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/getmilpa/core/main/art/lockup/milpa-lockup-v-color-dark.svg">
      <img src="https://raw.githubusercontent.com/getmilpa/core/main/art/lockup/milpa-lockup-v-color-light.svg" alt="Milpa" width="300">
    </picture>
  </a>
</p>

# Milpa HTTP Egress

Send an authorized PSR-7 request through a PSR-18 client that checks every
destination and limits each response. The library registers no plugin,
opens no sockets at construction and keeps no cookie jar.

## Install and use

```sh
composer require milpa/http-egress
```

Use PHP 8.3 or later. The default transport needs `ext-curl` with libcurl
7.85 or later. Composer autoloads the library. Omit it from plugin requirements.
Supply a PSR-17 response factory and stream factory. Obtain permission to
disclose the name, request fields and body **before** calling the client.

```php
use Milpa\HttpEgress\EgressClient;
use Milpa\HttpEgress\EgressConfig;
use Milpa\HttpEgress\EgressException;

$config = new EgressConfig(
    allowedHosts: [$host],
    maxRedirects: 0,
    maxResponseBytes: 1048576,
);
$client = new EgressClient($config, $responses, $streams);

try {
    $response = $client->sendRequest($request);
    $status = $response->getStatusCode();
} catch (EgressException $failure) {
    // Handle the failure locally. Keep the request and exception trace private.
}
```

For code that takes a callback, require `config/client.php` from this package.
Call the returned factory with `($responses, $streams, $config)` to obtain a
reusable `Closure(RequestInterface): ResponseInterface`. Both entry points
use the same client. HTTP 4xx and 5xx statuses are ordinary responses.
Request and network failures implement the corresponding PSR-18 interfaces.
Their `getRequest()` value can contain credentials.

## Destination policy

| Setting | Default | Constraint |
| --- | --- | --- |
| `allowedSchemes` | `['https']` | Explicitly opt in to `http`. Only these two schemes are supported. |
| `allowedPorts` | `null` | HTTPS uses 443 and HTTP uses 80. An explicit list replaces those defaults with 1 to 64 distinct integers from 1 to 65535 for all selected schemes. |
| `allowedHosts` | `null` | Up to 128 distinct rules. Null or an empty list leaves the address policy in force for every host. |
| `maxRedirects` | 0 | 0 to 5 additional requests. |
| `connectTimeoutSeconds` | 5 | 1 to 300 seconds. |
| `timeoutSeconds` | 15 | At least the connection timeout and at most 300 seconds per cURL attempt. |
| `maxResponseBytes` | 1048576 | 1 to 16777216 bytes per response, including intermediate bodies. |
| `verifyTls` | `true` | Mandatory for HTTPS. False is accepted only for HTTP-only configurations. |

`example.com` allows the exact name. `.example.com` allows proper subdomains
at any depth and excludes the apex. Use both entries to allow both forms.
Matching ignores ASCII case and one terminal root dot. Wildcards and local
suffixes are rejected. Use an absolute URI without user information, with
a canonical literal or an ASCII DNS name of at least two labels. International
names need validated ASCII IDNA labels and `ext-intl`. No IDNA conversion of
raw Unicode input is attempted. The client sees the URI components preserved
by your PSR-7 implementation. Validate raw input before any lossy parsing.

The native resolver requests A and AAAA records for the absolute DNS name.
All returned addresses must pass `IpPolicy`. An empty set fails. Literals
skip DNS and go through the same classification. The policy compares packed
bytes against conservative special-use exclusions. Native IPv6 must be in
`2000::/3`, excluding `2001::/23`, `2001:db8::/32`, `2002::/16` and `3fff::/20`.
IPv4 mapped (`::ffff:0:0/96`), translated (`::ffff:0:0:0/96`) and well-known
NAT64 (`64:ff9b::/96`) addresses use the embedded IPv4 policy. See `IpPolicy`
for the complete IPv4 table. Network-specific translations, split routing
and private services on public prefixes also need network-level enforcement.

## Transport and TLS

A fresh cURL handle pins the first admitted IP with `CURLOPT_RESOLVE` for
DNS names. Canonical literals connect directly. The validated host determines
the URL, Host field and TLS identity. HTTPS always verifies the certificate
chain against the configured trust store and checks the host name. HTTP is
plaintext. Enabling both schemes can permit a downgrade on a redirect.
Environment proxies and automatic redirects are disabled.

The adapter uses HTTP/1.1 and the URI's path and query. It discards fragments,
overridden request targets and connection-specific fields, supplies framing
and never sends proxy credentials. CONNECT and TRACE are rejected. The
outgoing body is buffered in memory. Limit it at the caller. Native DNS uses
the system resolver's own deadlines, outside the cURL timeout. A request chain
may consume a separate timeout and byte budget per hop.

Incoming body chunks are bounded before copying, after transfer framing and
without automatic content decompression. Apply a separate budget if decoding.
Headers share a separate 65536-byte limit. Interim fields and trailers are
discarded. Treat response content and headers as untrusted.

## Redirects and ports

With zero redirects, the first 3xx is returned intact. With a positive budget
the client follows only 301, 302, 303, 307 and 308. Each requires one nonempty
Location of at most 8192 bytes. Absolute and relative references use RFC 3986
path merging and dot removal. Encode commas, spaces and brackets outside IPv6 literals. The client rejects
ambiguous lists, malformed escapes, backslashes and invalid authorities.
It repeats the entire destination check, including DNS, on every hop.

A 303 changes the method to GET except for HEAD. A POST changes to GET on
301 and 302. These transitions discard the body and its metadata. Other
requests require a replayable body. A change of scheme, normalized host or
effective port drops Authorization, Proxy-Authorization, Cookie and custom
fields. Only Accept, Accept-Language, Accept-Encoding, Content-Type,
Content-Encoding and Content-Language can cross origins, plus the new Host.
A preserved body can cross origins. Allow only recipients authorized to
receive its contents. Keep redirects disabled when in doubt.

`HostResolverInterface` and `EgressTransportInterface` are trusted injection
points. Return every candidate address from the resolver. A transport must
honor the exact `ResolvedTarget`, verify TLS, perform one bounded exchange and
return a body with a known size. Direct construction of a target and direct
use of the raw adapter bypass client admission. Use `EgressClient` at the
application boundary.

[Contributing](CONTRIBUTING.md) · [Security](SECURITY.md) · [Apache-2.0](LICENSE)
Copyright 2026 Rodrigo Vicente - TeamX Agency.

Milpa is designed, built, and maintained by **[Rodrigo Vicente - TeamX Agency](https://teamx.agency/?utm_source=github&utm_medium=readme&utm_campaign=milpa&utm_content=http-egress)**.

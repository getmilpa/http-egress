---
name: http-egress
description: Send an authorized PSR-7 request through a destination policy with bounded responses.
---

# Using milpa/http-egress

Composer autoloads the library. Omit it from plugin requirements.

1. Authorize the disclosure before DNS. Supply PSR-17 response and stream factories.
2. In `Milpa\HttpEgress` create `new EgressConfig(allowedHosts: [$host], maxRedirects: 0, maxResponseBytes: 1048576)`. Use a normalized DNS name for an exact match. A leading dot requires a subdomain.
3. Create `new EgressClient($config, $responses, $streams)`. The default transport needs ext-curl with libcurl 7.85 or later. HTTPS on port 443 requires certificate and host verification.
4. Call `$client->sendRequest($request)`. Inspect the HTTP status, including redirects and errors. Catch `EgressException` without logging the request.
5. Enable at most five redirects only if every allowed destination can receive the body. Each hop checks all addresses, pins one and drops credentials across origins.

Apache-2.0 · (c) Rodrigo Vicente - TeamX Agency.

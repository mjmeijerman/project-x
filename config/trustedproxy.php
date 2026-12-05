<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Trusted proxies
|--------------------------------------------------------------------------
|
| PW-03 (High, docs/security/README.md): production terminates TLS in nginx and
| speaks plain HTTP to php-fpm, so `X-Forwarded-Proto: https` is the only evidence
| the application has that a request was encrypted. Unconfigured, Laravel ignores
| it - `isSecure()` is false, the session cookie goes out without `Secure`, and a
| learner who typed `http://` once sends it in clear.
|
| This is the key Laravel's own TrustProxies middleware reads at request time (it
| falls back to `config('trustedproxy.proxies')`), which is why it lives in a file
| of its own rather than in app.php: a value read once at boot from a cached config
| is a value that cannot be stated per deployment.
|
| Comma separated addresses, or `*` for "whoever is talking to me". Empty by default,
| and empty means trust nothing: a laptop and the test stack publish php-fpm on no
| route from outside, and believing a header anybody can write is how a proxy
| setting becomes a spoofing hole. Production sets `*` - see deploy/docker-compose.prod.yml,
| where nginx is the only thing that can reach the container (its port is published
| on 127.0.0.1, not on an interface a client can hit) and its address changes
| whenever compose recreates it.
|
| `*` stays a string on purpose: the middleware treats the string as "trust the peer
| that called me" and an array containing `*` as a CIDR to validate, which it is not.
|
*/

$proxies = trim((string) env('TRUSTED_PROXIES', ''));

return [

    'proxies' => in_array($proxies, ['*', '**'], true)
        ? $proxies
        : array_values(array_filter(array_map(
            static fn (string $proxy): string => trim($proxy),
            explode(',', $proxies),
        ))),

];

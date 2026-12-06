# 12. One `X-Content-Type-Options`, and a banner with no version in it

- **Status:** Accepted
- **Date:** 2026-12-05
- **Deciders:** Mark Meijerman

## Context

`PW-11` (Info, from the pentest in `docs/security/README.md`): the shipped stack announced
the nginx version in `Server:`, and every response carried `X-Content-Type-Options` twice -
once from nginx, once from the application.

Both halves are about a scan, not about a break. A banner tells an attacker which nginx
release to aim at, and the shipped image is `nginx:alpine` - a floating tag, so the exact
build is not written down anywhere in the repository, and a banner is the cheapest way to
learn it. The doubled header is the one that actually matters, because a doubled header is
a header some clients parse twice and a proxy may merge differently from the browser.

The retest (`docs/security/README.md`, the second run) measured the fixed image and found:

- `Server: nginx` - `server_tokens off` in `deploy/nginx.conf` takes the version out;
- exactly one `X-Content-Type-Options` - nginx sends it, and `fastcgi_hide_header` drops
  the copy PHP hands back, so the `/brand/*` files served without PHP are covered by the
  same line.

The build number the first pentest saw came from the pentest's own TLS proxy, not from the
instance: the harness terminated TLS in front of the stack and that container is the one
that answered the request. It was fixed there (`tls/nginx.conf`), which is why the second
run reads `nginx` and not `nginx/1.27.4`.

What is left is deliberate: the bare token `nginx`, and the same header set in two layers.

## Decision

The shipped stack keeps sending `Server: nginx` - the token, never the version - and keeps
setting `X-Content-Type-Options` twice at source, once per layer, with the proxy hiding the
inner one so the response carries a single copy.

The redundancy is the reason the header survives: nginx sends it for the files it serves
itself (`/brand/*`, the favicon, the built assets) and the application sends it for every
response it builds, and neither knows about the other's paths. Removing either leaves a
class of responses without the header.

Measured by: `curl -skD - -o /dev/null https://<instance>/brand/vakproef1/logo-96.png` prints
one `X-Content-Type-Options: nosniff` and one `Server` line with no version in it, and
`tests/Functional/Security/SecurityHeadersTest.php` holds the application's side in the
suite.

## What would change the decision

1. A proxy is put in front of nginx (a CDN, a load balancer, a WAF). That proxy is what
   answers `Server:` then, and it needs its own `server_tokens`-equivalent turned off - the
   instance cannot do it for them.
2. The application stops serving responses of its own (everything static, no PHP pages), in
   which case the header moves to nginx alone and the application's copy is deleted rather
   than kept "just in case".
3. A scanner in the pipeline starts reading the banner as a finding, in which case the
   `Server` line is removed with `more_clear_headers`-style configuration and this ADR is
   replaced, not appended to.

## Consequences

Easier: the same header on every response, whatever serves it, and no version to keep in
step with a package update.

Harder: two places set the header and only one of them is visible in a PHP test, so a
change in `deploy/nginx.conf` is verified by hand with the command above. That is the price
of covering the static files; the alternative was a header that disappears exactly on the
paths nobody greps for.

# Security review: attack runs against the image that ships

A pentest of Vakproef as it runs in production — the `vakproef/app:prod` image, `APP_ENV=production`,
`APP_DEBUG=false` — attacked from outside (no session, then a learner, then an admin), from the panel,
from the JSON API, and through a browser. Every finding below names the exact request that proves it
and the one-line fix, so the next reader does not have to believe this file: they run it.

Two runs, and the commit each was measured on is part of the evidence:

| run | image | commit | what it added |
|---|---|---|---|
| first | `vakproef/app:prod` @ `f008068` | `feat/pentest` | the eleven findings PW-01 to PW-11, the panel through `panel_login.mjs` |
| second (this file) | `vakproef/app:prod` @ `0c8e889` | `feat/pentest-full` | the upload path in a browser, time-shifted clocks, a second instance, races, bounded load, the scanners. PW-12 to PW-19 |
| retest (below) | `vakproef/app:retest` @ `7d11545` | `feat/pentest-retest` | the same eighteen findings (there is no PW-14) re-measured after #50, #53, #54 and #56 — a verdict each, and one still open |

A finding from the first run is re-verified where the second run re-measured it; where it was not, the
row says so instead of implying it. Nothing in `src/`, `app/`, `config/`, `docker/` or `deploy/` was
changed by either review: the harness lives in `docs/security/scripts/` and is the reproduction.

## The retest, on `7d11545` (2026-12-05)

The findings above were re-measured against `main` after the four fix pull requests, on a fresh
production image built from main — `vakproef/app:retest`, `docker/buildx-build.sh prod`, created
2026-12-05T13:37:20 from `7d11545`. Nothing in `src/`, `app/`, `config/`, `docker/`, `deploy/` or
`resources/` was touched to get these answers; the two code changes below are the harness, and each
says why.

**Verdicts.** `fixed` means the proving request now answers the way the recommendation asked;
`partially fixed` means the hole closed but the same finding still has a reachable half; `open` means
nothing changed; `no longer applicable` means the behaviour is unchanged and is now a recorded decision.

| finding | verdict | command | what it answered |
|---|---|---|---|
| PW-01 duplicate enrolment | fixed | `./stack.sh seed && python3 count.py && python3 race.py && python3 tokens.py` | one row, not two, and `enrollments_learner_id_course_id_unique` exists; 8 concurrent enrolments all answer 409 and add 0 rows; the API answers 201 then 409 |
| PW-02 unthrottled resend | fixed | `python3 abuse.py` | ten posts to `/uitnodiging/opnieuw` answer `302, 302, 302, 429 …`; 3 mails, not 10 |
| PW-03 cookie never Secure | fixed | `./stack.sh secure on; curl -skD - -o /dev/null https://127.0.0.1:3416/login` | with the shipped `SESSION_SECURE_COOKIE=true` both cookies carry `secure` and `Strict-Transport-Security: max-age=31536000; includeSubDomains` is present; with `false` the session cookie loses `secure` while the redirect is still `https` — the flag decides, not the proxy |
| PW-04 GET ends a session | fixed | `python3 sessions.py /tmp/pw/admin.json` then a POST with the shell's token | `GET /beheerder/terug-naar-beheer` → **405**, `Allow: POST`, impersonation still active; `POST` with the token → 302 `/admin` and the borrow is over. Afterwards `/admin` answers 302 `/admin/login`: the admin signs in again (unchanged, and not what this finding was about) |
| PW-05 API answers 302 | **open** | `python3 tokens.py`; then dispatch `/enrollments` through the kernel inside the container | `POST /enrollments` with no token and no `Accept` still answers 302 to `/login`; `bootstrap/cache/routes-v7.php` contains no `ForceJsonResponse`, so `routes/api.php:51` never runs under `route:cache` |
| PW-06 login throttle | partially fixed | `python3 throttle.py` | five wrong passwords for anna lock bram from the same address (`Te veel pogingen`), so the per-IP bucket exists; an account can still be locked by a stranger spending its own five guesses |
| PW-07 no CSP | fixed | `python3 headers.py` | every HTML page carries `Content-Security-Policy: default-src 'self'; … object-src 'none'` and a `Permissions-Policy` |
| PW-08 open Redis | no longer applicable | `docker exec vakproef-pentest-redis-1 redis-cli ping`; `grep -A4 '^  redis:' deploy/docker-compose.prod.yml` | still `PONG` with an empty `requirepass` — and ADR-0010 accepts that: the shipped service publishes no port and joins no network but the instance's own |
| PW-09 409 for a missing course | fixed | `python3 tokens.py` | an unknown course id answers 404 |
| PW-10 revoked page names the learner | no longer applicable | `python3 certificates.py` | unchanged (`200`, name, reason, `X-Robots-Tag: noindex`); ADR-0011 records it as the decision |
| PW-11 banner, doubled header | partially fixed | `curl -skD - -o /dev/null https://127.0.0.1:3416/brand/demo/logo-96.png` | one `X-Content-Type-Options`, not two; the instance's nginx answers `Server: nginx`; the build number came from this harness's own TLS proxy, which now sets `server_tokens off` as well |
| PW-12 host is the client's | fixed | `python3 hostheader.py` | `Host: evil.attacker.test` → **400** before a controller runs; a forged `X-Forwarded-Host` still mails a link, and the link is built from `APP_URL` |
| PW-13 no static files | fixed | `curl -sk -o /dev/null -w '%{http_code} %{content_type}\n' https://127.0.0.1:3416/css/filament/filament/app.css` | `200 text/css`, 700,812 bytes; `/js/filament/filament/app.js` `200`; `/brand/demo/logo-96.png` `200` |
| PW-15 SVG tracking pixel | fixed | `./uploads.sh` (journey 4) | the hostile SVG is refused by the pipeline: `/brand/demo/favicon.svg` is still `404` and `logo-96.png` is unchanged after the attempt |
| PW-16 the ceiling is the browser's | fixed | `./uploads.sh` (journey 5); `tests/Integration/Shared/FaviconSizeCeilingTest.php` | the ceiling moved into the pipeline as a 12 MB *input* limit, so a 696 kB file is shrunk rather than refused and a request that skips the field is still refused; the browser's 512 KB is advisory and always was |
| PW-17 race answers 500 | fixed | `python3 race.py` | `[302, 409, 409, 409, 200, 200, 200, 409]` — one acceptance, no 500, one account |
| PW-18 base image CVEs | partially fixed | `CVE_REPORT=/tmp/retest-trivy.json ./scripts/image-cve-gate.sh vakproef/app:retest` | 72 HIGH and 1 CRITICAL, 0 fixable (was 236 and 4); `composer audit` clean; the count cannot reach zero on a Debian base, so the gate fails on *fixable* findings and passes this image |
| PW-19 `APP_DEBUG=true` | open (Info) | `./debug.sh` | `1,133,030` bytes with 248 `vendor/laravel` lines, unchanged; the default is `false` in `config/app.php` and in `deploy/docker-compose.prod.yml`, so this needs an operator to switch it on |

PW-05 is the one an attacker can use today, and it is a one-line move: `ForceJsonResponse` has to be
prepended where it survives `route:cache` — `bootstrap/app.php` (`$middleware->api(prepend: …)`) or a
service provider, as Filament does — instead of at `routes/api.php:51`, which is not executed when the
image boots with a cached route table. The Pest test passed because the test suite runs without one.

### What changed since the first report

Four pull requests, and the finding ids each claimed:

| PR | branch | commits | ids |
|---|---|---|---|
| #50 | `feat/security-transport` | `bd0a4fb` (13 files, 840 insertions) | PW-03, PW-07, PW-11, PW-12 — `PinInstanceHost`, `SecurityHeaders`, `config/trustedproxy.php`, HSTS and `server_tokens off` in `deploy/` |
| #53 | `feat/uploads-race` | `4c9ba7b` (13 files, 801) | PW-15, PW-16, PW-17 — `SvgSelfContained`, `FaviconRenditions`, the invitation-redemption transaction |
| #54 | `feat/security-image` | `6f3009c` (8 files, 412) | PW-13, PW-18 — the `public-assets` volume, `scripts/image-cve-gate.sh`, `docker/smoke-prod-static.sh` |
| #56 | `feat/security-app` | `7d11545` (21 files, 616) | PW-01, PW-02, PW-04, PW-05, PW-06, PW-09 — the unique index, `throttle:3,1,invitation-resend`, POST-only exit, `ForceJsonResponse`, the per-IP login bucket, `CourseNotFound` |

Per-finding commits worth naming: `6c8dd0c` and `11a8bcf` (PW-01), `3deee6c` (PW-02), `8040bf3`
(PW-03/PW-07), `6909635` (PW-04), `34da718` (PW-05), `2f30c21` (PW-06), `bd31d0d` (PW-09), `a38a0ef`
(PW-13), `0af05fb` (PW-18 gate), `bfc3c0e` (PW-17), `002e1a7` (PW-16), `3d531d1` (PW-15), `375afae`
(PW-07, the cropper's data URLs).

Two changes arrived outside those four and are worth knowing when reading the numbers above: the
favicon ceiling became 12 MB of input (`pr-favicon-size`), and PW-10/PW-08 became ADRs 0011 and 0010
rather than fixes.

### What this retest did not do

- No new attack surface. This is the same eighteen requests against newer code: a fifth run that
  looks for new holes is a different job.
- No load, DoS or sustained brute force; `load.py` was not re-run.
- No TLS termination, DNS or HSTS-preload test — the proxy is still this repository's self-signed
  one, so what a real edge does with the same headers is not measured here.
- No multi-instance isolation (`isolation.py`): it needs two instances, and this run had one.
- No PHP-layer upload: the browser journey sends the crop, so the 12 MB input ceiling is pinned by
  `FaviconSizeCeilingTest`, not by an attack from here.
- No `semgrep`, `gitleaks` or `npm audit`: only trivy and `composer audit` were re-run.

### Harness changes, and why

- `lib.py` and the scripts that hardcoded `3420`-`3429` read `PENTEST_A`, `PENTEST_TLS`,
  `PENTEST_CLOCK`, `PENTEST_B`, `PENTEST_MAILPIT`, `PENTEST_DB` instead. This run happened in a
  delegate's port block while other stacks held 3420-3429; without that, two agents fight over a port.
- `compose.pentest.yml` takes `PENTEST_IMAGE` (the assets container copied `vakproef/app:prod`, so
  PW-13 would have been measured on the stale image) and passes `TRUSTED_PROXIES` through.
- `stack.sh secure on|off` now writes `true`/`false`. It used to pass the literal `off`, which
  Laravel's `env()` does not read as a boolean, so `secure off` measured a *Secure* cookie.
- `stack.sh` exports `TRUSTED_PROXIES` and `DEBUG_PORT`; `compose.pentest-debug.yml` takes the port.
- `tls/nginx.conf` sets `server_tokens off`: the proxy in front was the only thing printing a
  version, and that made PW-11 look un-fixed when the instance was already silent.
- `uploads.sh` runs the browser on `--network host` against `PENTEST_A` instead of `http://nginx`:
  since PW-12 every generated URL is pinned to `APP_URL`, and an in-network browser is redirected to
  an address it cannot resolve.
- `hostheader.py` treats a 400 with no form as an answer instead of crashing on a missing token.
- `tokens.py` gained the two cases the table cites it for: a duplicate enrolment (PW-01) and an
  unknown course (PW-09).
- `uploads/pentest.spec.ts` journey 4 asserted nothing about PW-15 (`favicon.svg` was `http-404`
  before and after, so `stored` compared two identical digests); it now asserts the icon did not
  change. The browser's own module (`playwright`) is not in the Playwright image: the journey needs
  `npm install --no-save playwright@1.56.0` in the container before `node panel_login.mjs`.

## The stack under test

`scripts/stack.sh up` builds nothing and starts nothing of its own beyond one compose project:
the production image, an nginx in front of it (`deploy/nginx.conf`, unmodified — the file that ships),
MariaDB, Redis and Mailpit. Ports 3420-3429, network `172.29.77.0/24`, so it never touches the
development stack or the CI gate's network.

Those ports are defaults, not law: `stack.sh` takes `APP_PORT`, `MARIADB_PORT`, `REDIS_PORT`,
`MAILPIT_PORT`, `MAILPIT_TEST_PORT`, `APP_PORT_B`, `TLS_PORT`, `CLOCK_PORT` and `DEBUG_PORT` from
the environment, `lib.py` and the provers take the addresses (`PENTEST_A`, `PENTEST_TLS`,
`PENTEST_CLOCK`, `PENTEST_B`, `PENTEST_MAILPIT`, `PENTEST_DB`), and `PENTEST_IMAGE` picks the image.
The retest below ran on 3410-3417 with its own image, because another stack held the defaults.

```sh
cd docs/security/scripts
./stack.sh up          # image + stack on 127.0.0.1:3420, mail catcher on :3424
./stack.sh seed        # demo admin, learners, invitations, one published course
```

### Fixtures

`./stack.sh seed` creates them; the passwords are throwaway and belong to a stack that is
already gone when you read this.

| account | password | second factor | what it is for |
|---|---|---|---|
| `admin@markmeijerman.eu` | `admin` | TOTP printed by `vakproef:dev-admin` on first run | the panel, impersonation, appearance |
| `anna@example.com` | whatever you type at `/uitnodiging/<token>` | TOTP printed by `E2eSeeder` | a learner with a course and progress |
| `bram@example.com`, `carlijn@example.com`, `daan@example.com` | — | — | invited-but-unused, a second course, an untouched third |

The demo admin password is public by design: `vakproef:dev-admin` refuses to run outside
`local` and `testing`, and `stack.sh seed` flips `APP_ENV` for that one command only.

Two deviations from the shipped compose, both deliberate and both in `compose.pentest.yml`:
`MAIL_MAILER=smtp` pointing at Mailpit (the image carries no `sendmail`, so otherwise no mail is
readable), and `DB_HOST=mariadb` instead of the host bridge (the shipped stack expects MariaDB on
`172.17.0.1`). Neither touches the code path a finding is about.

## Findings, first run

These are the original write-ups, unchanged, from `f008068` and `0c8e889`.

`PW-01` to `PW-11`. No Critical. One High (PW-03), and it is a deployment setting rather than code: two
lines in `deploy/` and `bootstrap/app.php`. Two Mediums are behaviour a learner or a stranger can trigger
against a live instance.

| id | severity | finding | proof |
|---|---|---|---|
| PW-01 | Medium | A learner token can enrol the same learner in the same course without limit: no unique constraint, no "already enrolled" rule. The course then appears twice in the learner's own list, and every call appends rows and fires events at 60/min per token. | `scripts/tokens.py`, `scripts/count.py` |
| PW-02 | Medium | Invitation resend (`POST /uitnodiging/opnieuw`) is unauthenticated and unthrottled: ten posts sent ten mails and rotated the live invitation link ten times. Any stranger who knows a learner's address can flood their inbox and keep the admin's link dead. Password reset, next to it, is throttled by the framework — the resend is not. | `scripts/abuse.py` |
| PW-03 | High | Behind the TLS proxy the session cookie is issued without `Secure`: `TrustProxies` is unconfigured, so `X-Forwarded-Proto: https` changes nothing, and nginx sends no HSTS. A learner who reaches `http://` once sends the cookie in clear. | `scripts/headers.py` |
| PW-04 | Low | `GET /beheerder/terug-naar-beheer` changes authentication state — it ends an impersonation and logs the learner guard out — with no CSRF token. A safe method doing a write, and a prefetch is enough. | `scripts/sessions.py` |
| PW-05 | Low | The JSON API answers `302` to `/login` instead of the documented `401` when the caller omits `Accept: application/json`. A contract wart: nothing leaks, but a client cannot tell "not authenticated" from "wrong URL". | `scripts/tokens.py` |
| PW-06 | Low | The learner login throttle is keyed on address **and** IP, with no per-IP bucket, and it locks the account rather than the client: after five wrong passwords the *correct* password is refused with "Te veel pogingen" for the rest of the window, while ten other accounts keep answering and `bram` from the same address is untouched. A stranger can lock a named learner out of their own training. (Second run re-measured both halves: `scripts/throttle.py`.) | `scripts/throttle.py` |
| PW-07 | Low | No `Content-Security-Policy` and no `Permissions-Policy` on any HTML page; `X-Frame-Options`, `X-Content-Type-Options` and `Referrer-Policy` come from nginx only. Defence in depth — nothing found this run is exploitable through the gap. | `scripts/headers.py` |
| PW-08 | Low | Redis is unauthenticated and holds sessions, cache and queues. In the shipped compose it is not published, so this needs a container on the app's network — but any future service on that network reads every session. | `compose.pentest.yml` note |
| PW-09 | Info | `POST /enrollments` for a course id that does not exist answers `409 course_not_published`, not `404`. The identifier is not confirmed either way, but the state name is wrong. | `scripts/tokens.py` |
| PW-10 | Info | A revoked certificate's public page publishes the learner's name and the revocation reason. Defensible by design; recorded so nobody "fixes" it later by accident. | `scripts/certificates.py` |
| PW-11 | Info | `Server: nginx/1.31.10` and a doubled `X-Content-Type-Options` header on `/brand/*`. Cosmetic. | `scripts/headers.py` |

Second run. The first six are new; PW-17 to PW-19 came out of the scanners and the races.

| id | severity | finding | proof |
|---|---|---|---|
| PW-12 | High | The `Host` header decides which host ends up in a password-reset or invitation mail. Ask for a reset with `Host: evil.attacker.test` and the learner receives `http://evil.attacker.test/wachtwoord-herstellen/<token>`; the token redeems on the honest host, so whoever set the header gets a live reset link for any address they can make a request about. `X-Forwarded-Host` is honoured too. | `scripts/hostheader.py` |
| PW-13 | Medium | `deploy/docker-compose.prod.yml` gives nginx `nginx.conf` and nothing else, so `/var/www/html/public` does not exist inside it: every static request (`/css/filament/...`, `/js/filament/...`, the fonts, `/build/...`) falls through `try_files` to Laravel and is answered 404. A customer deployment gets the panel without CSS or JS - no cropper, no Livewire, no upload. Reproduced, then worked around in the harness with a volume. | `scripts/uploads.sh`, nginx access log |
| PW-15 | Low | An SVG favicon may reference a third party. `FaviconRenditions::svgIsSelfContained` refuses `<script>`, `on*` handlers, `<foreignObject>`, `<!ENTITY` and `javascript:`, and lets `<image href="https://...">` through: the file is stored and served as the instance's icon, so every visitor's browser fetches the attacker's URL. Not script execution; a tracking pixel that the instance serves. | `scripts/uploads/pentest.spec.ts` |
| PW-16 | Low | The icon field's 512 KB limit is FilePond's, not the server's. The cropper listens on the input in the capture phase, so an over-limit file never reaches the size check: a 696,923-byte 6000x6000 PNG opened the cropper and the server stored the 512px crop the browser drew. No denial of service (the instance answered `/up` in 8 ms afterwards), but the limit is not a defence. | `scripts/uploads/pentest.spec.ts` |
| PW-17 | Low | An invitation link redeemed by eight simultaneous requests answers 500 to the losers (`SQLSTATE[HY000] 1020 Record has changed since last read`) instead of a clean "already used". One winner, one account, no leak - a lost update surfacing as a server error. | `scripts/race.py` |
| PW-18 | Medium | The image's base carries 236 HIGH and 4 CRITICAL known CVEs (Debian 13, `libxml2` CRITICAL, `linux-libc-dev` CRITICAL). The application's own dependencies are clean: `composer audit` no advisories, `npm audit --omit=dev` 0 vulnerabilities, `gitleaks` 0 findings over the history. The fix is a base bump plus a rebuild in the release routine, not a code change. | `scripts/ship.sh` |
| PW-19 | Info | With `APP_DEBUG=true` one forced 500 publishes 1,073,036 bytes of vendor stack trace with file paths and line numbers; with the shipped `false` the same failure is a plain error page. The image ships `false` and there is no `.env` in it, so this is a rule for operators, not a defect: never flip the flag on a host a stranger can reach. | `scripts/debug.sh` |

### PW-01 — duplicate enrolment

```sh
. /tmp/pentest-tokens.sh   # TRAINEE_TOKEN, minted with: php artisan vakproef:api-token anna@example.com --trainee
python3 scripts/tokens.py
```

```
{"id":"bf438d1a-ed90-4120-9c5e-016f4f2a09ac","learner_id":"00000000-0000-4000-8000-0000000b0001",
 "course_id":"00000000-0000-4000-8000-00000000c001", ...}   # 201, and anna already had
                                                            # 00000000-0000-4000-8000-0000000e0001
```

`mariadb -e "select id, learner_id, course_id from enrollments where learner_id=..."` returns two rows,
and `/mijn-cursussen` prints the course card twice.

Fix (one line each, both are needed): a rule in the enrol command — `already_enrolled` when the
repository finds an active enrolment for the learner and course — and a unique index on
`enrollments (learner_id, course_id)` in a migration. Tier: Medium.

### PW-02 — the resend endpoint that never sleeps

```sh
python3 scripts/abuse.py
```

```
10 resend posts: [302, 302, 302, 302, 302, 302, 302, 302, 302, 302]
mails before: 11
10 posts: [302, 302, 302, 302, 302, 302, 302, 302, 302, 302]
mails after: 21
```

The same script posts ten password resets and gets five mails, not ten, because `config/auth.php`
sets `passwords.users.throttle => 60`. Bounded against unbounded — that contrast is the finding.

Fix: `->middleware('throttle:3,1')` on the `uitnodiging.opnieuw` route, the way the second factor's
resend already carries `throttle:3,15,two-factor-resend`. Tier: Low.

### PW-03 — the cookie that is never Secure

```sh
curl -s -D - -o /dev/null -H 'X-Forwarded-Proto: https' http://127.0.0.1:3420/login | grep -i set-cookie
```

```
Set-Cookie: laravel-session=...; Max-Age=7200; path=/; httponly; samesite=lax
```

No `secure`. `bootstrap/app.php` never calls `trustProxies()`, so Laravel sees `http` no matter what
the proxy in front of it says, and `SESSION_SECURE_COOKIE` is not set in `deploy/docker-compose.prod.yml`.

Fix: `TrustProxies::at(['127.0.0.1'])` (or `->withMiddleware(fn ($m) => $m->trustProxies(at: '*'))` for the
single-nginx deployment) plus `SESSION_SECURE_COOKIE=true` in the production env, plus one
`add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;` in `deploy/nginx.conf`.
Tier: High — it is a two-line change to the deploy material and an auth cookie.

### PW-12 — the host in the mail is the client's to choose

```sh
python3 scripts/hostheader.py
```

```
Honest Host: 302 mails +1 link: http://127.0.0.1:3420/wachtwoord-herstellen/4f68e5aa...
Host: evil.attacker.test: 302 mails +1 link: http://evil.attacker.test/wachtwoord-herstellen/0e094bc7...
X-Forwarded-Host: evil.attacker.test: 302 mails +1 link: http://evil.attacker.test/wachtwoord-herstellen/c5aefe17...
== the same tokens, redeemed on the honest host
forged Host: redeem on A -> 200
```

The learner clicks the link in a mail they trust and lands on the attacker's host with a token that
works. Laravel builds these URLs from the request's host unless a root URL is pinned; `APP_URL` is set
in production but the reset and invitation routes are signed with `URL::temporarySignedRoute`, which
uses the current request.

Fix: pin the host for signed URLs — `URL::forceRootUrl(config('app.url'))` in `AppServiceProvider::boot()`,
and `->withMiddleware(fn ($m) => $m->trustHosts(allSubdomains: false))` so a foreign `Host` is refused
before it reaches a controller. Tier: High, and it is two lines.

### PW-13 — the deployment serves no static files

```sh
docker compose -f deploy/docker-compose.prod.yml config | sed -n '/nginx:/,/^[a-z]/p'
```

```
  nginx:
    image: nginx:alpine
    volumes:
      - ./nginx.conf:/etc/nginx/conf.d/default.conf:ro
```

`deploy/nginx.conf` sets `root /var/www/html/public;` and hands PHP to `app:9000`, but nothing mounts the
application's `public/` into the nginx container, so nginx has no files to serve: `try_files` falls
through to `/index.php` and Laravel answers 404 for every asset. The harness reproduced it exactly
(Filament's CSS and JS answering 404 with an HTML body, the browser refusing to apply them) and then
stopped being a customer: `compose.pentest.yml` grew an `assets` service that copies the image's
`public/` into a named volume which nginx mounts read-only.

Fix: the same volume in `deploy/docker-compose.prod.yml` — an `assets` one-shot from the app image and
`assets:/var/www/html/public:ro` on nginx — or serve the panel's assets from the app container and drop
the split. Tier: Medium, and the smoke test should assert one asset answers 200 with a CSS content type.

### PW-18 — what the scanners said

```sh
./scripts/ship.sh          # trivy 0.77.0, semgrep 1.188.0, gitleaks 8.30.1, composer:2.8, node:22
```

```
trivy fs: 0 vulnerabilities in composer.lock and package-lock.json, 0 committed secrets
semgrep: 23 rules on 635 files, 0 findings
gitleaks 8.30.1: 0 finding(s)
composer audit (locked): No security vulnerability advisories found
npm audit --omit=dev: found 0 vulnerabilities
trivy image vakproef/app:prod: Total 236 (HIGH 232, CRITICAL 4) - libxml2 CRITICAL, linux-libc-dev CRITICAL
```

The 236 are the base image, not the application: `linux-libc-dev` is kernel headers that no request
reaches, `libxml2` is reachable through PHP's XML extensions, which is what the panel uses to inspect an
uploaded SVG. Tier: Medium, and it belongs in a release routine rather than a pull request.

## What held, with the request that proves it

Everything here was attacked and refused; the sentence after each is the evidence, not a belief.

- **The second factor.** Password-only login lands on `/twee-factor` and nothing else opens (`/mijn-cursussen` 302). A spent TOTP step is refused on replay (302 back to `/twee-factor`), a wrong code likewise. Session id changes at the password step.
- **CSRF.** `POST /login` and `POST /wachtwoord-vergeten` without `_token` answer `419`.
- **IDOR.** As anna: `/mijn-cursussen/{bram's course}` 404, its lesson 404, `les/99` 404, `/mijn-certificaten` only her own. No identifier walked sideways.
- **Role separation.** As anna, `/admin`, `/admin/trainees`, `/admin/outbox` answer 403. While impersonating, `/admin` answers 403 too — the borrowed session is not a door into the panel — and `/beheerder/terug-naar-beheer` gives the panel back.
- **The API's abilities and ownership.** Learner token creating a course: 403. Admin token without `enrollments:write`: 403. Learner token enrolling somebody else: 403. Completing a lesson inside a foreign enrolment: 404, not 403. Invented, expired and revoked tokens all answer the same 401. Anonymous budget: 429 with `Retry-After: 59`.
- **The public certificate page.** Unknown reference 404, wrong alphabet (`A`, `E`, `I`, `O`, `U`, `L`) rejected before the lookup, 30/minute per IP, `X-Robots-Tag: noindex, nofollow`.
- **Tokens that are meant to die.** Invitation replay after acceptance: refused with a "already used" sentence. Reset link replay: refused. Reset mail: one per minute per address.
- **Stored XSS.** A course titled `<img src=x onerror=alert(1)>Cursus` and a lesson titled `<script>alert("lesson")</script>Les`, both accepted by the API as data, render escaped in the panel (`&lt;img` in the HTML, no live tag). Lesson bodies go through `app/Support/Markdown.php` with `html_input: strip` and `allow_unsafe_links: false`, so markdown is not a way in either.
- **The brand files.** An SVG icon containing `<script>` was placed and served: `Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox`, `X-Content-Type-Options: nosniff`. A PHP file renamed `logo-96.png` is served as `image/png` and never executed. Uploads are `acceptedFileTypes` + `maxSize`, admin-only, and the stored names are the rendition's, so the uploader never chooses a path.
- **SQL injection.** `grep -rn 'whereRaw\|selectRaw\|orderByRaw\|DB::select\|DB::statement' src app database` returns nothing: every query is Eloquent with bindings.
- **SSRF.** No `Http::` and no outbound client anywhere in `src/` or `app/`; the only `file_get_contents` calls read a local upload.
- **Enumeration.** Login with a known and an unknown address, wrong password, answers the same sentence in the same number of bytes; the panel's login is padded with a 200 ms timebox; password reset answers identically for both (`302`, 410 bytes).
- **What is not exposed.** `/.env`, `/.git/config`, `/storage/logs/laravel.log`, `/vendor/autoload.php`: 403 or 404. The image contains `.env.example` and no `.env`. The app runs as uid 1000. `/horizon` and every `/horizon/api/*` answer 403. `composer audit --no-dev`: no advisories.
- **Throttles that exist.** Panel login 5 attempts with a padded failure; `throttle:10,1` on `/certificates/{number}`; the named two-factor budgets (10/1 verify, 3/15 resend); API 60/min per token, 20/min anonymous, 300/min per IP. Measured again with a burst: 200 sign-in posts from a rotating address all answered 302, 200 certificate reads went 31x404 then 169x429, 100 API reads 60x200 then 40x429, and 500 `/up` requests at ten at a time held p50 13 ms / p95 17 ms with a visitor unaffected (`scripts/load.py`). The certificate wall cannot be spelled around: a trailing slash, a doubled slash, a query string and `HEAD` all landed in the same bucket, and forged `X-Forwarded-For`, `X-Real-IP` and `Forwarded` did not move it - the app trusts no proxy.
- **The upload path, through the browser.** The logo field opens the 4:1 cropper and never the favicon's; the favicon field opens its own square and never the logo's (the regression that shipped twice). A zip named `.png` and an SVG that runs a script are refused by the store and the served bytes are unchanged; a genuine image changes them, which is what makes "unchanged" mean something. A file named `../../../../etc/motd.png` is stored as the rendition's own name and the path 400s. (`scripts/uploads/pentest.spec.ts`)
- **Time-shifted tokens.** On a twin of instance A whose clock is moved: the invitation link is refused at +49h ("Deze uitnodiging is verlopen"), the API token answers 200 at +89d and 401 at +91d, and a TOTP code from a step 60 s in the past is refused while the current step's code is accepted. The session's idle deadline is the store's key TTL (7200 s, refreshed by every request), proven by deleting the keys and replaying the same cookie: 200 before, 302 after. (`scripts/expiry.py`)
- **Isolation between customers.** Every artefact instance A hands out is meaningless on instance B: A's session cookie 302 on B and on B's admin, A's API token 401, A's invitation link 404, and the brand files answer 200 on both because each serves its own - the digests differ (`3533261451dcd98d` vs `97ff03cf8cf36eb8`), which is the only version of that test worth running. A certificate number could not be tested: this stack's fixtures never complete a course, so there is none to carry across. (`scripts/isolation.py`)
- **Races.** Eight simultaneous redemptions of one invitation: one account, one winner (the losers' 500 is PW-17). Eight simultaneous self-enrolments of the free course: eight rows, which is PW-01 rather than a surprise. The outbox relay started twice at once: both passes report the same eleven messages, the final state is `dispatched`, no `event_id` appears twice and no enrolment has two certificates - the dedupe holds under a double run.

## Coverage: what was attacked, and what was not

OWASP Top 10 (2021), by item: A01 broken access control — IDOR over learner/course/lesson/certificate/enrolment ids, panel authorisation, impersonation, API ownership, ability scoping. A02 cryptographic failures — cookie flags, transport, TLS assumed terminated upstream. A03 injection — stored XSS in title/lesson/markdown/translation/appearance, SQL injection, header injection in mail. A04 insecure design — re-enrolment (PW-01), token lifetimes, invitation and reset token lifecycles. A05 misconfiguration — headers, banners, `APP_DEBUG`, directory listing, Horizon gate, Redis. A06 vulnerable components — `composer audit`. A07 identification and authentication failures — password + second factor, session fixation, spend-once TOTP, brute force and enumeration on both doors, reset flow. A08 integrity — Composer lock, image provenance not assessed. A09 logging and monitoring — correlation id present and inherited; event chain depth bounded by `EVENT_CHAIN_MAX_DEPTH`. A10 SSRF — no outbound client to reach.

Surfaces actually exercised: `/login`, `/twee-factor*`, `/uitnodiging/*`, `/wachtwoord-vergeten`, `/wachtwoord-herstellen/*`, `/mijn-cursussen*`, `/mijn-certificaten`, `/certificaten` (public), `/brand/*`, `/admin/*` (11 pages, read), `/beheerder/inloggen-als/*`, `/beheerder/terug-naar-beheer`, all eight API routes, `/.env`, `/.git`, `/vendor`, `/storage`, `/horizon*`, `/up`.

Not tested, and what would: **uploads written through the panel's Livewire component** — only the serving path and the component's configuration were checked; a browser journey (`tests/e2e/cropper.spec.ts` extended) would push a real upload through. **`APP_DEBUG=true` comparison** — not run, because no request produced a 500 to compare; it would take a forced failure plus the same image with the flag flipped. **Time-shifted tokens** — invitation and reset expiry were read from the code and the mail's own expiry line, not from an expired token; `lib.py` could be pointed at a container whose clock is moved. **TLS termination, HSTS preload, DNS** — the harness ran plain HTTP on localhost; a staging host behind the real proxy would be needed. **DoS and sustained brute force** — deliberately bounded to ten requests per endpoint. **Multi-instance isolation** — one instance by definition, so nothing to compare.

## Running it again

```sh
cd docs/security/scripts
./stack.sh up && ./stack.sh seed
python3 headers.py && python3 certificates.py && python3 sessions.py && python3 tokens.py && python3 abuse.py
./stack.sh down          # containers, volumes and network
```

The panel needs a browser: `scripts/panel_login.mjs` runs inside
`mcr.microsoft.com/playwright:v1.56.0-noble` and writes a storage state that `panel.py` and
`sessions.py` read with plain `requests`.

Two things about that container, both learned the hard way: it ships browsers but not the
`playwright` module, so the command needs `npm install --no-save playwright@1.56.0`; and since PW-12
every URL the application generates is pinned to `APP_URL`, so it runs with `--network host` and
`APP_URL=$PENTEST_A` — on the compose network, a redirect lands on a name the container cannot
resolve and the page becomes `chrome-error://chromewebdata/`.

```sh
totp=$(./stack.sh exec php -r 'require "/var/www/html/vendor/autoload.php"; echo Vakproef\Shared\Infrastructure\Account\DemoTwoFactor::keyFor("admin@markmeijerman.eu");')
docker run --rm --network host -v /tmp/pw:/pw -w /pw -e APP_URL="$PENTEST_A" -e ADMIN_TOTP="$totp" \
  mcr.microsoft.com/playwright:v1.56.0-noble \
  sh -c 'npm install --no-save playwright@1.56.0 && node /scripts/panel_login.mjs /pw/admin.json'
```

`./uploads.sh` does the same for the upload journey. `./debug.sh` (PW-19) and
`scripts/image-cve-gate.sh` (PW-18) need the image and a scanner container respectively; the gate is
the one `make ci` runs, so it is already pinned and offline-cacheable.

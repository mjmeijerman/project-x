# Security review: an attack run against the image that ships

One pentest of Vakproef as it runs in production — the `vakproef/app:prod` image, `APP_ENV=production`,
`APP_DEBUG=false` — attacked from outside (no session, then a learner, then an admin), from the panel,
and from the JSON API. Every finding below names the exact request that proves it and the one-line fix,
so the next reader does not have to believe this file: they run it.

Nothing in `src/`, `app/`, `config/`, `docker/` or `deploy/` was changed by this review. The harness
lives in `docs/security/scripts/` and is the reproduction.

## The stack under test

`scripts/stack.sh up` builds nothing and starts nothing of its own beyond one compose project:
the production image, an nginx in front of it (`deploy/nginx.conf`, unmodified — the file that ships),
MariaDB, Redis and Mailpit. Ports 3420-3429, network `172.29.77.0/24`, so it never touches the
development stack or the CI gate's network.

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

## Findings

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
| PW-06 | Low | The learner login throttle is keyed on address **and** IP, with no per-IP bucket. One address may try five passwords against every account in the instance, one account at a time. | `scripts/sessions.py` |
| PW-07 | Low | No `Content-Security-Policy` and no `Permissions-Policy` on any HTML page; `X-Frame-Options`, `X-Content-Type-Options` and `Referrer-Policy` come from nginx only. Defence in depth — nothing found this run is exploitable through the gap. | `scripts/headers.py` |
| PW-08 | Low | Redis is unauthenticated and holds sessions, cache and queues. In the shipped compose it is not published, so this needs a container on the app's network — but any future service on that network reads every session. | `compose.pentest.yml` note |
| PW-09 | Info | `POST /enrollments` for a course id that does not exist answers `409 course_not_published`, not `404`. The identifier is not confirmed either way, but the state name is wrong. | `scripts/tokens.py` |
| PW-10 | Info | A revoked certificate's public page publishes the learner's name and the revocation reason. Defensible by design; recorded so nobody "fixes" it later by accident. | `scripts/certificates.py` |
| PW-11 | Info | `Server: nginx/1.31.10` and a doubled `X-Content-Type-Options` header on `/brand/*`. Cosmetic. | `scripts/headers.py` |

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
- **Throttles that exist.** Panel login 5 attempts with a padded failure; `throttle:10,1` on `/certificates/{number}`; the named two-factor budgets (10/1 verify, 3/15 resend); API 60/min per token, 20/min anonymous, 300/min per IP.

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
`mcr.microsoft.com/playwright:v1.56.0-noble` on the compose network and writes a storage state that
`panel.py` reads with plain `requests`.

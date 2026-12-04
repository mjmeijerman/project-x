# The JSON API

Eight routes, one token, no sessions. Everything the panel and the learner shell do
over a browser session, an integration does over a token — the same write path, the same
policies, the same error codes.

The point of the API is the boundary: a course is published, a learner enrols, a lesson is
completed and a certificate is revoked without a browser. Nothing in the domain knows a
token exists; the token is how the request arrived.

## The surface

| Method | Path | Route name | Ability | Answer |
|---|---|---|---|---|
| GET | `/courses/{course}` | `courses.show` | none | 200, or 404 for a course this instance does not have |
| POST | `/enrollments` | `enrollments.store` | `enrollments:write` | 201, 409 `course_not_published`, 422 |
| POST | `/enrollments/{enrollment}/lessons/{lesson}` | `enrollments.lessons.complete` | `enrollments:write` | 200, 404 `enrollment_not_found`, 409 |
| POST | `/courses` | `courses.store` | `courses:write` | 201, 422 |
| POST | `/courses/{course}/lessons` | `courses.lessons.store` | `courses:write` | 201, 404, 409 `course_archived` |
| POST | `/courses/{course}/publish` | `courses.publish` | `courses:write` | 200, 409 `course_without_lessons` |
| POST | `/courses/{course}/archive` | `courses.archive` | `courses:write` | 200, 404 |
| POST | `/certificates/{certificate}/revoke` | `certificates.revoke` | `certificates:revoke` | 200, 404, 409 already revoked |

No `/api` prefix: the API answers on the same paths the shell uses, because the instance is
one application and a prefix would only say "this is the other door".

`tests/Functional/Api/RouteInventoryTest.php` enumerates this table from the route
collection in both directions: a route in the file and not in the test fails, and a route in
the test and not in the file fails. A new API route therefore cannot arrive without its
guard, its ability and its row here being looked at.

## One token, and what it is

`POST /enrollments` without a `Authorization: Bearer <token>` header is a 401. So is a header
with a token that was never issued, one that has expired, and one whose account was revoked
or removed — the four are deliberately indistinguishable, because telling them apart tells
an attacker which guess was close.

A token belongs to one account, an admin or a learner, and carries a list of abilities.
Both account kinds share one `personal_access_tokens` table on the `shared` connection: the
tokenable type is the account kind, the id is the account's id (a UUID for a learner).

```
Authorization: Bearer 12|8fK2...            # the id, a pipe, the secret
```

### Issuing one

```bash
docker compose exec app php artisan vakproef:api-token beheer@example.com
docker compose exec app php artisan vakproef:api-token anna@example.com --trainee
docker compose exec app php artisan vakproef:api-token beheer@example.com --ability=courses:write
docker compose exec app php artisan vakproef:api-token beheer@example.com --revoke
```

The plain token is printed once, on its own line, and never stored: the row holds a hash.
Anything that can read the operator's terminal — a scrollback, a log shipper — can read the
token, so redirect it into a file:

```bash
docker compose exec -T app php artisan vakproef:api-token beheer@example.com > token.txt
```

It lives `API_TOKEN_LIFETIME_DAYS` days (default 90) and then answers 401 like any other
stale token. A token is not refreshed; the operator issues a new one and revokes the old.

**Why the shell and not a button in the panel.** A token is a secret that lives for months
and needs no second factor at every call. Whoever can run artisan already has the far
stronger thing — root on the instance, which can read the database and mint anything — so a
"create token" screen would add an admin page, an audit question and a second way to mint
secrets for a job that happens once per integration. The second factor is not bypassed by
this: it is not reachable with a password and a code, and it is never the weaker of the two
doors.

### Abilities, and what they are not

An ability is scope, not identity. `courses:write` says "this token may ask to write
courses"; it does not say the caller may. Two questions, in this order:

1. **May this token ask for this kind of work?** Sanctum's ability check, before any
   controller runs. Wrong ability is a 403 with `{"message": "Invalid ability provided."}`.
2. **May this account do it?** The policy, called from the controller. A learner token that
   was issued `courses:write` (a mistake an operator can make) gets past step 1 and is
   refused by `CoursePolicy` at step 2, also a 403.

What the operator gets when they do not narrow it:

| Account kind | Default abilities |
|---|---|
| admin | `courses:write`, `certificates:revoke` |
| learner | `enrollments:write` |

A learner's token never carries `courses:write` by default: there is no flow in which it
would be the right answer.

### Ownership

`POST /enrollments` with a `learner_id` that is not the token's account is a 403 — the
payload names somebody else, and there is no version of that request that should work.
Completing a lesson in somebody else's enrollment is a **404**: the enrollment exists, but
not for this caller, and an API that answers 403 there hands out a list of which enrollment
ids are real.

## The budget

Every request is charged to one or two buckets, in this order, all inside a 60-second window:

| Bucket | Key | Limit | Config |
|---|---|---|---|
| address, always | `api:ip:<address>` | 300/min | `API_THROTTLE_PER_IP_CEILING` |
| token, when the header is shaped like a token | `api:token:<sha256>` | 60/min | `API_THROTTLE_PER_TOKEN` |
| address, when there is no usable token | `api:ip:<address>:anonymous` | 20/min | `API_THROTTLE_PER_IP` |

The ceiling is what makes the whole thing hold. A token is a name and gets a minute of its
own; an address is shared by everybody behind it, so its anonymous budget is smaller. But a
string that *looks* like a token was never issued is free to invent, and a limiter that
trusted the shape would hand out a fresh bucket for every invented one — so every caller
also counts against a ceiling per address, and a flood from one place is never free.

A refused request answers 429 with `Retry-After` (seconds), `X-RateLimit-Limit` and
`X-RateLimit-Remaining: 0`. A counted request carries the last two headers as well.

**Why the throttle is written by hand.** Two reasons, both of them the framework's:

- A named limiter (`throttle:api`) returns `Limit` objects keyed by one thing, and this API
  needs "address always, token when there is one, address again when there is not" — three
  buckets with three different limits from one request. That is a `handle()`, not a config.
- The framework sorts route middleware by class against a priority list that ranks
  "authenticates" above "throttle", and the `api` group's binding middleware drags
  authentication to the front of every API route. `throttle:api` would therefore run *after*
  the token check and never count a 401 — the cheapest request an attacker can make, and the
  one the budget exists for. `App\Http\Middleware\ApiThrottle` is not in that list, and
  `bootstrap/app.php` puts it in front of `AuthenticatesRequests` in the priority list, so
  the order in `routes/api.php` is the order that runs. `tests/Functional/Api/ApiThrottleTest.php`
  is what says so: it counts a caller without a token and gets a 429.

A subclass of the framework's `ThrottleRequests` would not have escaped that sort — it is
matched by its parent class. That is why the class is a thin `handle()` of its own and not an
extension of anything.

## Errors

Every refusal has the shape the domain already uses for HTTP refusals: a code and a sentence
from `lang/<locale>/errors.php`. The status is what changes.

| Status | When | Body |
|---|---|---|
| 401 | no token, stale token, revoked or removed account | `{"message": "Unauthenticated."}` |
| 403 | the token lacks the ability, or the account may not act | `{"message": "Invalid ability provided."}` / `{"error": "<code>"}` |
| 404 | no such course, certificate, or enrollment for this learner | `{"error": "enrollment_not_found", ...}` |
| 409 | a domain rule refused: draft course, archived course, course without lessons | `{"error": "course_not_published", ...}` |
| 422 | the payload failed validation | `{"message": ..., "errors": {...}}` |
| 429 | a bucket is empty | `{"message": "Too Many Requests."}` |

Validation and authorisation stay outside the event path, as everywhere else: a listener
never decides a 403.

## What a write does

The controller validates, authorises and dispatches exactly one intent event — the same
chain the browser goes through, in the same request:

```
POST /enrollments
  -> EnrollmentController@store   validation, policy, one intent event
  -> EnrollmentRequested          listener -> EnrollLearner command
  -> LearnerEnrolled              recorded by the aggregate, written to the outbox
  <- 201 with the enrollment, its curriculum from the projection, not from the body
```

A client that sends `course_id` and gets back a curriculum did not send the curriculum, and
could not have: it comes from the projection Catalog published. That is the boundary working
over HTTP instead of over a page.

`X-Correlation-Id` is accepted and echoed; without one, the middleware assigns one. It is on
every event and command in the chain, so "why was this certificate issued" is one query in
the log.

## Keeping a removal a removal

A token is a session that does not need a browser, so removing an account has to end it. The
two removal handlers write through the query builder — fast, and it skips Eloquent's model
events — so nothing in the model layer can be relied on to notice. The handlers call the
`ApiTokens` port in the same place they end the sessions, and
`tests/Integration/Shared/ApiTokenRevocationTest.php` is what says the call is still there: a
live token row after a removal is a key in somebody's pipeline that outlives the person's
access.

Clearing a second factor is *not* a removal: those tokens keep working, because a token never
had a second factor to clear.

## Configuration

| Variable | Default | Meaning |
|---|---|---|
| `API_TOKEN_LIFETIME_DAYS` | 90 | How long an issued token lives |
| `API_THROTTLE_PER_TOKEN` | 60 | Requests per minute per token |
| `API_THROTTLE_PER_IP` | 20 | Requests per minute per address without a usable token |
| `API_THROTTLE_PER_IP_CEILING` | 300 | Requests per minute per address, whatever it carries |
| `SANCTUM_TOKEN_PREFIX` | empty | Optional prefix on the token id |

No session guard is connected to Sanctum (`config/sanctum.php` lists none on purpose): the
API is token-only, so a browser cookie is not a way in.

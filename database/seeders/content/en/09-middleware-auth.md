---
title: Middleware, guards en authenticatie
order: 9
slug: middleware-auth
minutes: 45
---

# Middleware, guards en authenticatie

## What you learn here

- What middleware is, where it sits in the request pipeline, and what `terminate()` does.
- The `web` and `api` groups, and how to register a custom alias in `bootstrap/app.php`.
- The `auth` guard: session versus token, `Auth::attempt()`, and `redirectGuestsTo()`.
- Rate limiting with `throttle` and a custom `RateLimiter::for()` definition.
- When to use Breeze and when to build auth yourself, and where Sanctum fits in.

## Explanation

In Laravel, middleware forms a pipeline that every request passes through before reaching a controller, and the single rule to remember is that if you do not call `$next($request)`, the request stops. The request pipeline order is fixed: global middleware first, then the group middleware (`web` or `api`), then per-route middleware, and finally the controller. The `web` group provides sessions, cookies, CSRF protection, and route model binding, while the `api` group omits sessions and CSRF but adds throttling. You register custom middleware aliases and append middleware to groups in `bootstrap/app.php` on Laravel 11 and later, or in `app/Http/Kernel.php` on Laravel 10. A guard answers one question—whether a user is attached to the current request—and Laravel ships two you will actually use: the `session` guard for Blade apps and the `sanctum`/`token` guard for API clients sending a Bearer header. Logging in with the session guard is essentially `Auth::attempt()` followed by `session()->regenerate()` to prevent session fixation, and logging out requires `Auth::logout()`, `session()->invalidate()`, and `session()->regenerateToken()` to also refresh the CSRF token. Rate limiting via `throttle:5,1` caps attempts per IP per minute, but for login you should define a named limiter keyed on both email and IP so that a shared office IP does not lock everyone out and an attacker cannot simply rotate addresses. Breeze is a solid starting point when you need a working auth flow within a day, but building it yourself keeps dependencies small and teaches you exactly what the `auth` middleware does under the hood. Sanctum belongs to API tokens and cookie-based SPA authentication; it is not a replacement for Blade session auth, and mixing the two creates duplicate authentication and duplicate bugs. The classic mistake is applying the default `auth` guard, which redirects guests to a login page, on an API route instead of `auth:sanctum`, which returns a proper 401. `redirectGuestsTo()` lets you customize where unauthenticated users are sent, which is critical when a web app and an API share the same domain. In production you should set `SESSION_DRIVER=database`, and the choice between session and token determines which middleware sits in the `web` group versus on your API routes.

## When you are done

- [ ] `php artisan route:list --path=dashboard -v` shows `auth` in the middleware list.
- [ ] `php artisan route:list --path=login -v` shows `guest` and `throttle:5,1`.
- [ ] `./vendor/bin/pest tests/Feature/AuthTest.php` passes.
- [ ] `php artisan test` stays green (including the default installation tests).
- [ ] `curl -s -o /dev/null -w '%{http_code}' -X POST localhost:8000/login -d 'email=a@b.c&password=x'` prints `419` — CSRF blocks the request, which is correct.
- [ ] `php artisan test --filter=beheerder` prints two green tests.

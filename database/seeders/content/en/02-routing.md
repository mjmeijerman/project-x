---
title: Routing
order: 2
slug: routing
minutes: 40
---

# Routing

## What you learn here

- Defining routes with `Route::get`, `Route::post`, `Route::view`, and `Route::redirect`.
- Working with route parameters, optional parameters, and `where` constraints.
- Applying route-model binding: implicit by type, explicit by column, and understanding why it can trigger N+1 queries.
- Generating CRUD endpoints with resource routes and the seven associated methods.
- Using named routes, the `route()` helper, and the fallback route.
- Debugging with `php artisan route:list` and understanding why closures break `route:cache`.

## Explanation

In Laravel, every route lives in `routes/web.php` rather than in controller attributes, so you see your entire URL surface in one file. A route is a single line that pairs an HTTP verb, a URI pattern, and a target — either a `[Controller::class, 'method']` array or a closure. Parameters go between curly braces and are passed as method arguments in order; you can constrain them with `where` or `whereNumber`, and make them optional with a trailing `?`. Route-model binding lets you type-hint an Eloquent model and Laravel resolves it automatically, returning a 404 when the record is missing — but be aware that each bound model is one query, and looping over its relations silently triggers the N+1 problem. You can override the lookup column with `getRouteKeyName()` on the model, or register a fully custom resolver with `Route::bind()` in a service provider. `Route::resource()` generates the seven standard CRUD routes in one line, and `Route::apiResource()` drops `create` and `edit` for API endpoints. Named routes are effectively mandatory: every `route()` helper call in Blade or a redirect depends on the name, and a typo becomes a runtime error. A `Route::fallback()` at the bottom of your table lets you customise the 404 page or funnel unknown paths into a SPA. Closures in the route file are fine for prototypes but break `php artisan route:cache`, so in production code every route should point to a controller method. You group routes with `prefix`, `name`, and `middleware` to avoid repetition, and since Laravel 11 you must explicitly register `routes/api.php` in `bootstrap/app.php` to enable API routing. For debugging, `php artisan route:list` (with `--path`, `--name`, or `-v` for middleware) is the first command you run whenever a routing question arises. A path that exists but is hit with the wrong HTTP method returns 405, not 404 — the same behaviour as Symfony — which is why a missing `@method('PUT')` in a form looks like a mysterious error.

## When you are done

- [ ] `php artisan route:list --path=cursussen` shows index, show, and the nested module route, each with its own name.
- [ ] `php artisan route:list -v --name=courses.show` displays the `web` middleware.
- [ ] `curl -s -o /dev/null -w '%{http_code}' localhost:8000/cursussen` prints `200`.
- [ ] `curl -s -o /dev/null -w '%{http_code}' localhost:8000/courses/does-not-exist` prints `404`.
- [ ] `curl -s -o /dev/null -w '%{http_code}' localhost:8000/cursussen/Bestaat!` prints `404` (constraint).
- [ ] `php artisan route:cache` succeeds (no closures in the route table), followed by `php artisan route:clear`.

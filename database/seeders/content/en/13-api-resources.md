---
title: API's met resources en Sanctum
order: 13
slug: api-resources
minutes: 50
---

# API's met resources en Sanctum

## What you learn here

- The difference between `routes/api.php` and `routes/web.php`, and the `api` middleware group.
- Installing Sanctum with `php artisan install:api`, issuing tokens, and using `Sanctum::actingAs` in tests.
- `JsonResource`: the `data` wrapper, `meta`, `links`, and when to disable the wrapper.
- Filtering, sorting, and paginating without SQL injection and without passing `request()->all()` into your query.
- Idempotency via an `Idempotency-Key` header and a single, consistent error shape for all errors.

## Explanation

A JSON API in Laravel is not a separate framework; it is the same router and Eloquent with a different middleware group. The `routes/api.php` file lives in the `api` group, which means no session, no CSRF, a `throttle:api` limiter, and the `/api` prefix, while `routes/web.php` keeps session, cookies, and CSRF. You create the API route file and install Sanctum in one step with `php artisan install:api`, which also publishes and runs the `personal_access_tokens` migration and reminds you to add the `HasApiTokens` trait to your User model. Sanctum issues per-client bearer tokens that you attach to routes via the `auth:sanctum` middleware, and you should mount your endpoints under a version prefix such as `v1` so that breaking changes never affect existing clients. A `JsonResource` is the single place where you decide the shape of your JSON, letting you rename database columns without breaking the API contract that your clients rely on. When you pass a paginator to `CourseResource::collection()`, Laravel automatically wraps the result in `data`, `links`, and `meta`, and calling `withQueryString()` on the paginator preserves your active filters in every pagination link. If you need to remove the `data` wrapper entirely, `JsonResource::withoutWrapping()` in `AppServiceProvider::boot()` is the switch, but doing so mid-project is a breaking change for every client. For filtering and sorting you must never pass `request()->all()` into a query; instead you define a strict whitelist in a FormRequest and apply each optional filter with `when()`, capping `per_page` to prevent a database denial-of-service. Idempotency is enforced by requiring an `Idempotency-Key` header on mutating endpoints and caching the response under that key so a retried request returns the same result rather than creating a duplicate. Finally, you configure `shouldRenderJsonWhen` in `bootstrap/app.php` so that every exception on an API route is rendered as a single, consistent JSON error shape, and validation errors keep Laravel's standard `422` format with per-field `errors`.

## When you are done

- [ ] `php artisan route:list --path=api` shows three routes under `api/v1`.
- [ ] `./vendor/bin/pest tests/Feature/ApiCourseTest.php` passes.
- [ ] `php artisan test` remains green.
- [ ] `curl -s -o /dev/null -w '%{http_code}' localhost:8000/api/v1/courses` prints `401`.
- [ ] `grep -n 'withQueryString' app/Http/Controllers/Api/V1/CourseController.php` prints a line.
- [ ] `php artisan route:list --path=api -v` shows `auth:sanctum` on every route.

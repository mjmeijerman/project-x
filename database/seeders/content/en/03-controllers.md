---
title: Controllers
order: 3
slug: controllers
minutes: 35
---

# Controllers

## What you learn here

- Generate a controller and recognize the seven resource methods.
- Apply dependency injection in the constructor versus in the action method.
- Build single-action controllers using `__invoke`.
- Attach middleware to a controller or to a single method.
- Use the response types: `View`, `JsonResponse`, `RedirectResponse`, `Response`, and `abort()`.
- Understand why a controller should not build queries and where that logic belongs instead.

## Explanation

Laravel controllers are plain PHP classes resolved by the service container, unlike Symfony's registered services that require explicit Response return types. You generate them with Artisan commands that create the proper directory structure, including resource controllers with seven standard methods, invokable single-action controllers, and API controllers. The base Controller class is optional, and Laravel's router automatically converts return values—Views become HTML, arrays become JSON, strings become 200 responses. Constructor injection works as expected, with dependencies living for exactly one request since the controller is instantiated per request. You can also inject dependencies directly into action methods when they depend on route parameters or are expensive to construct. Single-action controllers using `__invoke` are ideal for non-CRUD operations like dashboards, exports, or webhooks, making routing and class naming more expressive. In Laravel 11 and later, middleware is attached via the `HasMiddleware` interface with a static `middleware()` method, replacing the older constructor-based approach. The POST-redirect-GET pattern remains essential: after a successful store or update, you redirect rather than return a view to prevent duplicate submissions on refresh. Common response types include `View` for HTML, `JsonResponse` for API data, `RedirectResponse` for navigation, `Response` for raw output, and `abort()` for HTTP exceptions. Return types on controller methods are strongly recommended, especially when using Larastan at level 8, as they catch type mismatches before runtime. The module also covers refactoring existing route-table closures into proper resource controllers, which improves testability and keeps the routing file clean. The most important architectural rule is keeping controllers thin: validate input, call one service or repository method, and choose a response—query building belongs in model scopes or dedicated query-builder classes.

## When you are done

- [ ] `php artisan route:list --path=cursussen` shows four unique routes, with `courses.export` listed before `courses.show`.
- [ ] `php artisan route:cache` succeeds — no closures remain in `routes/web.php`.
- [ ] `curl -s -o /dev/null -w '%{http_code}' localhost:8000/cursussen/export` prints `200`.
- [ ] `curl -s localhost:8000/cursussen/export | head -1` prints a CSV header row.
- [ ] `grep -c 'function (' routes/web.php` prints `1` or fewer (only the fallback may remain).
- [ ] `php artisan route:list -v --name=courses.store` shows the `web` middleware and, if added, `auth`.

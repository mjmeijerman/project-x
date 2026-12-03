---
title: De request-levenscyclus
order: 1
slug: levenscyclus
minutes: 40
---

# De request-levenscyclus

## What you learn here

- What `public/index.php` does and why it is intentionally minimal.
- How `bootstrap/app.php` replaces the legacy `Http/Kernel.php` since Laravel 11.
- The middleware pipeline as Laravel's equivalent of Symfony's kernel events.
- Where the service container is built and when it actually resolves classes.
- The Laravel directory structure alongside Symfony's.

## Explanation

This lesson traces a single HTTP request through Laravel from the moment it hits the web server until the response is sent back to the browser. Everything starts at `public/index.php`, a deliberately tiny entry point that loads Composer's autoloader, retrieves the configured `Application` from `bootstrap/app.php`, and hands the captured request to it. Since Laravel 11, `bootstrap/app.php` has replaced the old `app/Http/Kernel.php` and `app/Console/Kernel.php` classes, centralising routing, middleware registration, and exception handling in one fluent configuration file. Instead of Symfony's kernel-event system, Laravel pushes the request through a PSR-15-style middleware pipeline where each middleware receives the request and a `$next` closure, allowing work before and after the downstream handler. The pipeline order is simply the order of the array in the HTTP kernel, and you can override it with `$middleware->priority()` when two middlewares genuinely need a different sequence. Exceptions are handled by a single `Handler` class configured via `withExceptions()`, where you register `render()`, `report()`, and `dontReport()` closures rather than attaching listeners to a `kernel.exception` event. The service container is created at bootstrap time but resolved lazily through reflection the first time a class is requested, and the result is cached as a singleton for the lifetime of the process. Because Laravel does not compile a container like Symfony's `ContainerBuilder`, the real performance levers are `config:cache`, route caching, and `optimize` rather than container compilation. Under long-running processes such as Octane or queue workers the application is booted once and reused, so any per-request state must live in a scoped binding or the request object itself. The standard `/up` health-check route runs the kernel without a database and returns 200, making it ideal for load balancers and CI pipelines. Controllers receive their dependencies through constructor injection resolved by the container, so a `CourseRepository` is injected automatically as long as the class is resolvable. The debugging order to remember is: `public/index.php`, then `bootstrap/app.php`, then global middleware, route middleware, the controller, the response flowing back through the middleware stack, and finally `terminate()` for post-response work like logging.

## When you are done

- [ ] `php artisan route:list -v` shows `App\Http\Middleware\TraceRequest` on the `/up` route.
- [ ] `curl -si localhost:8000/up | grep -i x-trace` prints a line containing an id.
- [ ] `tail -n 5 storage/logs/laravel.log` shows `trace.in` followed by `trace.uit` with the same id.
- [ ] Running `php artisan config:clear` and curling again produces the same result (no cache surprises).
- [ ] `php artisan about` still runs without errors after your changes.

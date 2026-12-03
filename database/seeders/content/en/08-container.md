---
title: De service container en providers
order: 8
slug: container
minutes: 45
---

# De service container en providers

## What you learn here

- What the container does when you call app(CourseRepository::class) and why most resolution is autowiring.
- The four binding variants—bind, singleton, scoped, instance—and when to use each.
- Binding an interface to an implementation, and contextual binding for targeted exceptions.
- Service providers: the difference between register() and boot(), and where they are registered.
- Facades as static proxies: how they work, why they remain testable, and where they become a liability.

## Explanation

Unlike Symfony's compiled services.yaml, Laravel's container resolves classes on demand via reflection, with no explicit IDs or build step. When a class has a constructor with no required arguments, the container simply instantiates it; otherwise you must provide a binding. The four binding variants—bind, singleton, scoped, and instance—control whether you get a fresh object, one per application, one per request, or a pre-built instance. When a constructor needs extra arguments, you supply a closure that receives the container and returns the configured object. Contextual binding lets you give a specific consumer a different implementation of the same interface, acting as a targeted exception to the global binding. Service providers are the home for all bindings: register() runs first and is where you bind, while boot() runs after all registrations and is where you register routes, observers, and other side effects. A useful review rule: if you see app() or make() inside register(), the code is wrong because other services may not yet be registered. Since Laravel 11, providers are listed in bootstrap/providers.php rather than config/app.php, and deferrable providers defer their registration until one of their bindings is actually requested. Facades are static proxies that forward calls through the container via __callStatic, making them testable by swapping the underlying instance. The real danger of facades is hiding dependencies from method signatures, so the convention is to use them in controllers, jobs, and commands while injecting plain services into domain classes. The @method annotations in a facade's docblock are essential for static analysis tools like Larastan to understand the calls. Because there is a single container shared across HTTP, console, and queue contexts, app(SomeService::class) works identically everywhere—unlike Symfony's separate HTTP and console kernels.

## When you are done

- [ ] php artisan tinker --execute="echo get_class(app(App\Contracts\CertificateStorage::class));" prints App\Services\FilesystemCertificateStorage.
- [ ] php artisan tinker --execute="echo app(App\Contracts\CertificateStorage::class) === app(App\Contracts\CertificateStorage::class) ? 'singleton' : 'new';" prints singleton.
- [ ] grep -n 'singleton' app/Providers/CertificateServiceProvider.php prints a line.
- [ ] grep -n 'when(' app/Providers/CertificateServiceProvider.php prints a line (contextual binding).
- [ ] php artisan route:list --path=certificaten shows your route.
- [ ] curl -s -o /dev/null -w '%{http_code}' localhost:8000/certificates/DOES-NOT-EXIST prints 404.
- [ ] php artisan config:clear && php artisan about runs without errors.
- [ ] php artisan test stays green—with a test using $this->app->instance(CertificateStorage::class, new InMemoryCertificateStorage()).

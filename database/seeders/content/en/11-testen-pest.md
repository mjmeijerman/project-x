---
title: Testen met Pest
order: 11
slug: testen-pest
minutes: 60
---

# Testen met Pest

## What you learn here

- Installing Pest alongside an existing PHPUnit setup and understanding what `tests/Pest.php` does.
- Using `RefreshDatabase`, factories, and states to write tests that create their own data.
- Distinguishing feature tests from unit tests and knowing where to prove what.
- Applying `Http::fake`, `Queue::fake`, and `Event::fake`—and recognizing when a fake renders your test meaningless.
- Writing datasets and arch-tests, including the pitfall of an arch-test that never runs because it sits outside a defined test suite.

## Explanation

Pest is a thin, readable layer over PHPUnit that removes class boilerplate while keeping the same runner and assertions. Installing it in a Laravel 13 project requires a single `composer require` with the `-W` flag to resolve PHPUnit version conflicts, followed by a `tests/Pest.php` file that binds the Laravel `TestCase` and `RefreshDatabase` to your Feature suite. Without that binding, tests inherit the bare PHPUnit `TestCase` and you get a cryptic "Call to undefined method" error. Feature tests exercise the full HTTP stack—middleware, CSRF, sessions—while unit tests isolate a single class without the app, database, or HTTP layer. Factories and states let each test create exactly the rows it needs, replacing shared Doctrine-style fixture sets with self-contained one-liners like `Course::factory()->published()->create()`. Laravel's fakes (`Http::fake`, `Queue::fake`, `Event::fake`, `Bus::fake`, `Notification::fake`, `Storage::fake`) swap real services for stubs in the container so you can assert what was sent, pushed, or dispatched without touching the network. Two critical warnings apply: a bare `Http::fake()` blocks all outgoing requests and returns an empty 200, making a passing test prove nothing, and `Queue::fake()` means the job body never executes, so business logic inside a job must be tested separately. Datasets let one test cover many input/output pairs with named keys that appear in the output, making it immediately clear which case failed. Arch-tests enforce code conventions such as no `dd()` calls and final controllers directly in CI, but they must live inside a defined test suite—placing them in `tests/ArchTest.php` means `phpunit.xml` never picks them up. The `--compact` flag gives one line per test, ideal for CI pipelines, while `--parallel` requires the dedicated `pestphp/pest-plugin-parallel` package. `php artisan test` is simply a wrapper around the same Pest runner and produces identical results.

## When you are done

- [ ] `./vendor/bin/pest` prints `passed` with at least 20 tests.
- [ ] `./vendor/bin/pest tests/Unit` is green, including the arch-tests.
- [ ] `./vendor/bin/pest --filter=Coupon` prints two green tests.
- [ ] `./vendor/bin/pest --testsuite=Unit` is green.
- [ ] `./vendor/bin/pest --compact` is green, and the arch-test fails as soon as you add a `dd()` call to a controller.
- [ ] `php artisan test` gives the same result as `./vendor/bin/pest`.

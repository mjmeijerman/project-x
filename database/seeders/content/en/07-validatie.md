---
title: Validatie
order: 7
slug: validatie
minutes: 35
---

# Validatie

## What you learn here

- Use `$request->validate()` and `$request->validated()` without opening yourself to mass assignment.
- Generate a FormRequest with `authorize()`, `rules()`, `messages()`, and `attributes()`.
- Write custom rules with `Rule::unique()->ignore()`, `Rule::in()`, and a dedicated `ValidationRule` class.
- Handle errors in Blade with `$errors`, `@error`, `old()`, error bags, and the 422 JSON response for API clients.
- Understand why Laravel validation sits alongside your domain logic rather than inside it.

## Explanation

In Laravel, validation targets the request itself rather than a DTO, using inline rule arrays, FormRequest classes, or standalone `Validator` instances. The three levels are inline validation in the controller, FormRequest classes that separate `authorize()` from `rules()`, and `Validator::make()` for non-HTTP data such as CSV imports or queue-job payloads. `$request->validate()` returns only the validated fields, so `Model::create($validated)` stays safe against mass assignment even with a broad `$fillable`. On failure, Laravel throws a `ValidationException` that the exception handler converts into a redirect with session errors for HTML requests, or a 422 JSON response when the client sends `Accept: application/json`. FormRequest classes also let you add `attributes()` for friendly field names and `messages()` for custom error text, and `authorize()` returning `false` yields a 403 before any rule is evaluated. Custom rules implement the `ValidationRule` interface with a `validate()` method and a `$fail` closure, letting you encode domain-specific constraints like reserved slugs. In Blade, `$errors` and `old()` repopulate failed forms, while `validateWithBag()` supports multiple forms on a single page. `prepareForValidation()` normalizes input before rules run, and `withValidator()` (or `after()` in Laravel 11+) handles cross-field checks after validation completes. For API clients, the 422 body contains a structured `errors` object keyed by field name, and you can publish and translate the validation language files with `php artisan lang:publish`. Finally, Laravel validation is input validation, not domain validation: invariants such as "a course cannot be published without at least one module" belong in an action or model, not in `rules()`.

## When you are done

- [ ] `curl -s -o /dev/null -w '%{http_code}' -X POST localhost:8000/cursussen -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{}'` prints `422`.
- [ ] `curl -s -X POST localhost:8000/cursussen -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"slug":"nieuw","title":"X","estimated_minutes":30}' | grep -c 'gereserveerd'` prints `1`.
- [ ] `curl -s -X POST localhost:8000/cursussen -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"slug":"nieuw","title":"X","estimated_minutes":30}' | grep -c '422'` prints `0` — the status is in the header, not the body.
- [ ] `grep -n 'old(' resources/views/courses/create.blade.php` prints at least one line.
- [ ] `grep -c 'validate(' app/Http/Controllers/CourseController.php` prints `0`.
- [ ] `php artisan lang:publish` has been run and `lang/en/validation.php` exists.
- [ ] `php artisan test` stays green.

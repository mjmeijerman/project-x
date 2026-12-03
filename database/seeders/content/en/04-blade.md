---
title: Blade
order: 4
slug: blade
minutes: 45
---

# Blade

## What you learn here

- Blade syntax: `{{ }}`, `{!! !!}`, directives, and when to use each.
- Layouts with `@extends`/`@section` versus components with slots, and why Laravel is moving toward components.
- `@foreach`, `@forelse`, and `@can` without turning templates into logic soup.
- Escaping: why `{{ }}` is safe and `{!! !!}` must be a deliberate choice.
- `vite()` with Sass, and what to do when there is no Node build.

## Explanation

Blade is Laravel's template engine that compiles to plain PHP files cached in `storage/framework/views`, and unlike Twig's sandboxed approach it trusts you to keep logic out of templates. The basics are small: `{{ }}` prints and escapes output, `{!! !!}` prints raw HTML, and directives starting with `@` handle conditionals, loops, and permissions. `@foreach` iterates over collections, while `@forelse` adds an `@empty` branch so you never need a separate if-check for empty lists. Escaping is the default safety net: `{{ }}` applies `htmlspecialchars` with `ENT_QUOTES`, so you should only use `{!! !!}` for trusted, self-generated HTML like markdown output. The classic layout pattern uses `@extends` and `@section` with `@yield` in a parent template, but Laravel now steers you toward components with `@props`, slots, and the `x-` prefix. In components, the `:` prefix means a PHP expression while a bare attribute is a string, `$slot` holds the content between tags, and undeclared attributes land in `$attributes` for forwarding. `@can` checks a Gate or policy for authorization, `@include` inherits all parent variables (which makes it fragile), and `@once` ensures a block runs only once even when a component renders multiple times. For data needed on every page, a view composer in `AppServiceProvider` is the idiomatic replacement for a Twig extension or a kernel listener. Error handling uses `$errors` (a `ViewErrorBag`) with `@error`/`@enderror` and `old()` to repopulate form fields, separating validation logic in controllers from display in Blade. Asset management is delegated to Vite: `@vite([...])` reads `public/build/manifest.json`, so a fresh clone without `npm run build` will throw an exception unless you fall back to a plain `<link>` tag. Every POST form needs `@csrf` to avoid a 419 error, and `@method('PUT')` lets you simulate non-GET verbs through a standard form. In CI, run `php artisan view:cache` before deploy to catch syntax errors in the pipeline, and `php artisan view:clear` to flush stale compiled views during development.

## When you are done

- [ ] `php artisan view:cache` succeeds without exception (all Blade compiles).
- [ ] `curl -s localhost:8000/cursussen | grep -c 'course-card'` prints at least `1`.
- [ ] `curl -s localhost:8000/cursussen | grep -c 'Cursus bewerken'` prints `0` as a guest.
- [ ] `curl -s localhost:8000/cursussen | grep -c '&lt;script&gt;'` prints at least `1` (escaping works).
- [ ] `curl -s localhost:8000/cursussen | grep -c '<script>alert'` prints `0` (no raw injection).
- [ ] `php artisan view:clear` followed by a fresh curl gives the same result.

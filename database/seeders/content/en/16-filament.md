---
title: Filament — an admin panel without CRUD code
order: 16
slug: filament
minutes: 45
---

# Filament — an admin panel without CRUD code

## What you learn here

- Installing Filament with Composer and `filament:install --panels`, and what the generated `AdminPanelProvider` does.
- Generating a resource with `make:filament-resource` and understanding the Filament 5 file structure (form, table, pages).
- Building forms with `TextInput`, `Select::make()->relationship()`, and `Toggle`, and tables with `TextColumn`, `IconColumn`, `TernaryFilter`, and bulk actions.
- Restricting panel access by implementing `FilamentUser` and writing `canAccessPanel()` on the `User` model.
- Reusing existing Laravel policies so Filament hides unauthorized actions and blocks pages automatically.

## Explanation

Filament is an admin framework built on top of Livewire that generates a full CRUD resource per model — a table, a form, and list/create/edit pages — without you writing controllers or routes. Installation is a two-step process: you require the package via Composer and then run `php artisan filament:install --panels`, which creates an `AdminPanelProvider` and publishes the CSS and JS assets the panel needs to render. The panel provider is the central configuration: it defines the path, discovers resources and widgets by scanning directories, and registers middleware, so adding a new resource is simply adding a file to the right folder. By default every authenticated user can access the panel, which is a common security mistake; the fix is to implement the `FilamentUser` interface on your `User` model and return a boolean from `canAccessPanel()`. In Filament 5, `make:filament-resource` splits a resource into five files — the resource class, a form schema, a table schema, and three page classes — making each part independently testable and the resource class far more readable than the single-class approach of Filament 3. A form is a list of components such as `TextInput`, `Select` with `->relationship()` for searchable foreign-key dropdowns, and `Toggle`, where `->required()` mirrors your validation rules but does not replace them. A table is a list of columns like `TextColumn`, `IconColumn` for booleans, and `->counts()` for eager-loaded relation counts, plus filters and bulk actions, and the `searchable()` and `sortable()` modifiers translate directly into `where like` and `order by` clauses that need proper indexes at scale. Filament reuses your existing Laravel policies: if your `CoursePolicy` defines `viewAny`, `create`, `update`, and `delete`, the framework automatically hides forbidden buttons and blocks unauthorized pages, so you never write a second authorization layer. Dashboard widgets are Livewire components that expose a `getStats()` method and can self-refresh with a poll interval, but you should be mindful of the query cost when several widgets are open simultaneously. You should not use Filament for customer-facing portals or embed business logic inside a resource; a resource is an admin screen, and the underlying service or model remains the single source of truth. When you have more than ten resources, group them with `$navigationGroup` and order them with `$navigationSort` to keep the sidebar usable, and profile your table queries with a query counter before shipping a dashboard with many relation columns.

## When you are done

- [ ] `php artisan route:list --path=admin` shows `admin/courses`, `admin/courses/create`, and `admin/courses/{record}/edit`.
- [ ] `php artisan route:list --path=admin` also shows `admin/login`.
- [ ] `./vendor/bin/pest tests/Feature/FilamentPanelTest.php` passes.
- [ ] `curl -s -o /dev/null -w '%{http_code}' localhost:8000/admin/login` returns `200`.
- [ ] `grep -n 'canAccessPanel' app/Models/User.php` prints a matching line.
- [ ] `ls public/css/filament/filament/app.css` exists (assets published).
- [ ] `./vendor/bin/pest` stays green.

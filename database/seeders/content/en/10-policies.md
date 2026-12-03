---
title: Gates en policies — autorisatie zonder pakket
order: 10
slug: policies
minutes: 40
---

# Gates en policies — autorisatie zonder pakket

## What you learn here

- The difference between a Gate and a Policy, and the naming convention that lets Laravel discover policies automatically.
- How to call `authorize()`, `can()`, `Gate::allows()`, and `@can` in Blade, and where each belongs.
- How to implement roles without a package: a column, a policy method, and `Gate::before()` for the admin shortcut.
- How to test policies as unit tests (no database) and as feature tests (with `actingAs` and a real 403).
- What to carry over from Symfony voters (named abilities, no inline strings) and what to discard (the central decision manager and its strategies).

## Explanation

Laravel offers two authorization primitives: Gates for standalone questions and Policies for model-specific actions, and the rule is simple — if the question hangs off a model, use a policy; otherwise, use a gate. A Gate is a named closure that receives the authenticated User as its first argument, while a Policy is a class in `app/Policies` whose methods (`viewAny`, `view`, `create`, `update`, `delete`) each take the user and the model instance. Laravel discovers policies automatically by convention (`App\Models\Course` → `App\Policies\CoursePolicy`), so no registration is needed unless you deviate from the naming rule. You can invoke authorization in four places: via `$this->authorize()` in a controller, `@can` in Blade, `$user->can()` / `$user->cannot()` in plain code, or the `can:ability,model` route middleware. The key asymmetry in the API is that `viewAny` and `create` receive only the user (no model), and adding a model parameter to those methods will throw an `ArgumentCountError`. Since Laravel 11, the `AuthorizesRequests` trait is no longer mixed into the base Controller, so you must add it explicitly to any controller that calls `authorize()`. Roles do not require a package: a single `role` column, a helper method on the model, and a `Gate::before()` closure that returns `true` for admins (or `null` to defer to the policy) cover most real-world needs. `Gate::before()` returning `null` means "no opinion, continue to the policy," while returning `false` would accidentally block the admin — a subtle trap to watch for. If you eventually need multiple roles per user, a `roles` table with a many-to-many relation is the natural next step, but a single enum column with three values is rarely a problem in practice. Testing a policy has two complementary layers: a unit test that instantiates the policy class and asserts its return values without a database, and a feature test that hits the real route with `actingAs()` and expects a 403. The unit test proves the rule is correct; the feature test proves the route actually wires the policy in — skipping either one lets a common bug (a correct policy that is never called) slip through. From Symfony's voter model you carry over the habit of naming abilities as constants and never inventing them inline in a controller, but you discard the central `access_decision_manager` with its affirmative/unanimous strategies, because Laravel lets you compose the logic directly inside each method.

## When you are done

- [ ] `php artisan route:list --path=cursussen` shows four routes.
- [ ] `./vendor/bin/pest tests/Feature/CoursePolicyTest.php` is green.
- [ ] `./vendor/bin/pest tests/Unit/CoursePolicyUnitTest.php` is green.
- [ ] `php artisan tinker --execute="echo app(App\Policies\CoursePolicy::class)::class;"` prints `App\Policies\CoursePolicy`.
- [ ] `php artisan test --filter=403` prints at least one green test.
- [ ] `grep -n 'Gate::before' app/Providers/AppServiceProvider.php` prints a line.

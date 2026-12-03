---
title: Larastan level 8 en Pint
order: 12
slug: larastan8
minutes: 50
---

# Larastan level 8 en Pint

## What you learn here

- Install Larastan and configure `phpstan.neon` at level 8.
- Use generics on relations: why `/** @return BelongsTo<User, $this> */` matters and what it catches.
- Annotate `@property`, `@property-read`, and `@morph` correctly.
- Treat a baseline as debt registration, and aim for "no baseline" as the goal.
- Configure Pint with `declare_strict_types`, and follow the order: Pint first, then PHPStan, then tests.

## Explanation

PHPStan does not understand Laravel out of the box, so Larastan provides the extension that tells it what `belongsTo()` returns, what `$request->validate()` yields, and what a facade call means. Without Larastan, level 8 on a Laravel project is unachievable; with it, it becomes a half-day job. Level 8 is the highest official level and adds one rule over level 7: `null` can no longer be used silently. Every `Model::find()` can return `null`, every `$request->user()` can too, and level 8 demands that you handle it explicitly. You install Larastan and Pint via Composer, create a `phpstan.neon` that includes the Larastan extension and sets `level: 8`, and run `./vendor/bin/phpstan analyse --no-progress` (the flag keeps CI logs readable). Larastan reads your migrations and casts, so a column that is `nullable()` in a migration but not typed as `?string` in your model will produce a level-8 error. Generics on relations are mandatory at level 8: without `/** @return BelongsTo<User, $this> */`, `$course->owner` is `mixed`, and a wrong model in the annotation is caught immediately by PHPStan. For `MorphTo` relations the target model is genuinely unknown, so `Model` as the first generic parameter is correct, not vague. You annotate frequently used columns with `@property` and relations or accessors with `@property-read` in the class docblock, keeping only columns you actually use. A baseline registers existing errors so you can start clean, but it is debt: every line is a mistake nobody sees anymore, and on a new project it should stay empty. Pint is Laravel's formatter; with `declare_strict_types` it adds `declare(strict_types=1);` to every file, which changes runtime behaviour by throwing `TypeError` instead of silently coercing types. The CI order is Pint (`--test`) first, then PHPStan, then Pest, because formatting errors cost seconds while tests cost minutes. The three most common level-8 errors are a missing return type on a controller method, an `array` without a value type, and a nullable model from `find()` that you dereference without a null check.

## When you are done

- [ ] `./vendor/bin/phpstan analyse --no-progress` prints zero errors.
- [ ] `./vendor/bin/phpstan analyse --no-progress app/Models` is green.
- [ ] `grep -n 'level: 8' phpstan.neon` prints a line.
- [ ] `./vendor/bin/pint --test` prints `passed`.
- [ ] `./vendor/bin/pest` stays green after enabling `declare_strict_types`.
- [ ] `grep -rn '@return BelongsTo<' app/Models` prints at least one line.
- [ ] Set one relation annotation on the wrong model and verify PHPStan fails; then revert it.

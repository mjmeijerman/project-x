---
title: Migraties, seeders en factories
order: 5
slug: migraties
minutes: 45
---

# Migraties, seeders en factories

## What you learn here

- Create, write, and roll back a Laravel migration.
- Use the schema-builder for column types, defaults, indexes, and foreign keys.
- Distinguish between `migrate`, `migrate:fresh`, `migrate:refresh`, and `migrate:rollback`.
- Separate seeders (reference data) from factories (random test data).
- Understand why Laravel requires a meaningful `down()` and has no schema-diff equivalent.

## Explanation

Unlike Doctrine, where you migrate a schema described in mapping, Laravel migrations are written directly in PHP using the schema-builder, making the migration file the single source of truth for your database structure. This lesson uses a training-platform domain with four tables — courses, course_modules, participants, and enrollments — to build, seed, and reset a database in seconds. A migration is a class with `up()` and `down()` methods, timestamped so Laravel executes them in order, and you generate them with `php artisan make:migration` or `php artisan make:model -mf`. You learn the full column-type vocabulary (id, string, text, json, boolean, decimal, enum, uuid, timestamps, softDeletes) and how to add indexes and foreign keys via `->constrained()`. The daily command set — `migrate`, `migrate:status`, `migrate:rollback`, `migrate:refresh`, and `migrate:fresh` — lets you roll back, reset, or reseed a database, with `migrate:fresh` being faster but destructive because it skips `down()`. Modifying an existing table requires a new migration with `Schema::table()` and `->change()`, and you should split schema changes, data backfills, and index adjustments into separate migrations so each can be rolled back independently. Seeders populate reference data such as roles and demo courses, while factories generate random test data through Faker, called from a seeder with `Model::factory()->count(50)->create()`. Because there is no entity-mapping to diff against, you must write every schema change by hand, which is more work but also more transparent than Doctrine's `doctrine:migrations:diff` approach. You should test migrations against a real MariaDB database rather than SQLite in-memory, since column-type and index behaviour can differ and only surface in production. Finally, `php artisan migrate --pretend` acts as a dry-run so you can inspect the generated SQL before touching a populated database.

## When you are done

- [ ] `php artisan migrate:fresh --seed` completes without errors and prints the seeding step.
- [ ] `php artisan migrate:status` shows all migrations (standard + your four tables) as `Ran`.
- [ ] `php artisan migrate:rollback --step=1` rolls back your last migration cleanly, followed by `php artisan migrate`.
- [ ] `php artisan tinker --execute="echo App\Models\Enrollment::count();"` prints 50 or more.
- [ ] `mysql -u mentor -p mentor -e "SHOW INDEX FROM enrollments;"` displays the unique index on `participant_id, course_id`.
- [ ] `mysql -u mentor -p mentor -e "SHOW CREATE TABLE enrollments\G"` shows two foreign keys with `ON DELETE CASCADE`.
- [ ] `php artisan migrate:fresh` also succeeds on a second database (`DB_DATABASE=mentor_test`).

---
title: Setup en gereedschap
order: 0
slug: setup
minutes: 45
---

# Setup en gereedschap

## What you learn here

- Create a Laravel project with `laravel new` and with `composer create-project`.
- Check the required PHP version and extensions with a single command.
- Use Sail (Docker) or skip it, and understand why that is a per-team decision.
- Compare the project structure side by side with Symfony, directory by directory.
- Run your first `php artisan` commands: `about`, `serve`, `migrate`, `tinker`.

## Explanation

This module sets up your Laravel development environment from scratch, giving you a working project connected to a database and a clear mental map of every directory. Laravel 12/13 requires PHP 8.2 or higher, and you verify your setup with a single `php -v` and `php -m` check before creating the project. You create the project either with the `laravel new` installer (which asks about starter kit, test framework, and database) or with `composer create-project laravel/laravel` for non-interactive CI pipelines. Artisan is Laravel's unified console: `about` gives you a one-screen health check of PHP, database, cache, and queue; `serve` starts the built-in dev server; `tinker` opens a REPL with your app loaded; and `migrate` runs your schema changes. Sail is a thin Docker Compose wrapper that pins PHP version, extensions, and services (MariaDB, Redis, Mailpit) so your local environment matches your colleagues' and the CI pipeline's. The trade-off is a slower container filesystem and more complex Xdebug configuration, so the choice is ultimately a team decision. Two `php.ini` settings—`memory_limit` (at least 256M) and `upload_max_filesize`/`post_max_size`—will save you an afternoon of debugging if you set them correctly, especially inside the Sail container. The project structure is deliberately flatter than Symfony: application code lives in `app/` instead of `src/`, generated files go to `storage/` instead of `var/`, and there is no `services.yaml` because Laravel relies on convention plus a handful of service providers. The `public/` directory is the document root because `public/index.php` is the only file that should ever be executed over HTTP, keeping `.env`, `storage/`, and source code unreachable from the web. Database conventions are baked in: plural snake_case table names, an auto-incrementing `id` primary key, and `created_at`/`updated_at` timestamps that you never have to define manually. In PHPStorm you point the interpreter at your local PHP or the Sail container, enable the Laravel plugin for autocomplete on `route()`, `config()`, and Blade, and configure Xdebug with `XDEBUG_MODE=debug`. You commit `.env.example` with the same keys but no values, and keep the real `.env` out of version control. The final proof that everything works is opening `http://127.0.0.1:8000` and seeing the welcome page rendered by the single default route in `routes/web.php`.

## When you are done

- [ ] `php -v` prints 8.2 or higher (8.5 in the job stack).
- [ ] `composer --version` prints Composer 2.x.
- [ ] `php artisan about` shows `Database` without errors and `Environment` = `local`.
- [ ] `php artisan migrate` ends with `DONE` and `php artisan migrate:status` shows all migrations as `Ran`.
- [ ] `php artisan serve` starts and `curl -s -o /dev/null -w '%{http_code}' localhost:8000` prints `200`.
- [ ] `docs/omgeving.txt` exists and contains the output of `php artisan about`.
- [ ] `git status` (in your own repo) does not show `.env` as a tracked file.

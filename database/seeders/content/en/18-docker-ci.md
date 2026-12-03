---
title: Docker en CI
order: 18
slug: docker-ci
minutes: 60
---

# Docker en CI

## Wat je hier leert

- A multi-stage Dockerfile using composer for vendor, node for assets, and php-fpm-alpine for runtime.
- A compose.yaml with app, nginx, mariadb, redis, and a Horizon worker.
- Why opcache.validate_timestamps=0 belongs in production and not in development.
- A CI pipeline (GitHub Actions and Bitbucket Pipelines) that runs Pint, PHPStan, Pest, and the frontend build.
- What goes wrong when you run the gates in CI for the first time — including the specific errors that surfaced.

## Uitleg

This module connects two things you previously did by hand: a consistent environment and an automated check that runs on every push. The deliberate order is to get your quality gates green locally first, then write the Dockerfile, and finally wire up the pipeline that runs the same three commands. The multi-stage Dockerfile uses a composer stage for vendor dependencies, a node stage for frontend assets, and a php-fpm-alpine stage for the runtime, so the final image contains no build tools. Copying composer.json and composer.lock before the full source is a cache trick: if only application code changes, Docker reuses the vendor layer. The --no-scripts flag on the first composer run is intentional because artisan does not exist yet in the image, and a subsequent dump-autoload does the real work. PHP-FPM does not serve HTTP; nginx handles that with a four-line config using try_files for Laravel routing and fastcgi_pass to the app container on port 9000. In production, opcache.validate_timestamps=0 eliminates per-request stat calls, but in development it is a trap because changed files keep running until you restart php-fpm. The compose file defines five services—app, web, mariadb, redis, and a Horizon worker—where the worker is the same image started with a different command. The ${DB_PASSWORD:?...} syntax makes docker compose config fail immediately if the variable is missing, which is better than a hardcoded default. The entrypoint script uses set -e so a failed migration aborts the container, and exec "$@" so the process becomes PID 1 and handles SIGTERM gracefully. The CI pipeline runs Pint, PHPStan, and Pest in that order because style is the cheapest error to catch, type errors cost more to explain, and tests are the slowest. The real lesson from the author's first CI run is not "run tests more often" but that the three gates together form a single command, and that is what CI executes. Running them separately locally means CI discovers the combination of failures that no single local run would have caught.

## Klaar als

- [ ] docker compose config runs without errors with DB_PASSWORD and DB_ROOT_PASSWORD set.
- [ ] docker compose config fails without those variables (that is the check you want).
- [ ] python3 -c "import yaml; yaml.safe_load(open('.github/workflows/ci.yml'))" produces no error.
- [ ] ./vendor/bin/pint --test prints passed.
- [ ] ./vendor/bin/phpstan analyse --no-progress --memory-limit=1G prints 0 errors.
- [ ] ./vendor/bin/pest --compact is green.
- [ ] docker compose build app builds successfully (or you honestly note that the daemon was not running).

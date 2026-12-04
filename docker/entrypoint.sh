#!/bin/sh
# Prepares the application before the container's main process starts.
# Shared by dev and prod; behaviour is driven by APP_ENV.
set -eu

APP_ROOT=/var/www/html

# A container has to boot before .env is trusted, so the wait needs a driver without
# one. It names the app's connection, never a driver this image does not carry:
# MariaDB is the only supported one (docs/adr/0008-one-database.md), and a fallback to
# anything else turns a missing variable into a queue that writes to a local file.
if [ -z "${DB_CONNECTION:-}" ]; then
    export DB_CONNECTION=mysql
    echo "entrypoint: DB_CONNECTION unset, assuming mysql (the only supported driver)" >&2
fi

wait_for_database() {
    [ "${DB_CONNECTION}" = "mysql" ] || return 0

    php -r '
        $host = getenv("DB_HOST") ?: "127.0.0.1";
        $port = getenv("DB_PORT") ?: "3306";
        $user = getenv("DB_USERNAME") ?: "root";
        $pass = getenv("DB_PASSWORD") ?: "";
        for ($try = 1; $try <= 60; $try++) {
            try {
                new PDO(sprintf("mysql:host=%s;port=%s", $host, $port), $user, $pass);
                exit(0);
            } catch (Throwable) {
                sleep(1);
            }
        }
        fwrite(STDERR, "database not reachable, giving up\n");
        exit(1);
    '
}

wait_for_redis() {
    [ -n "${REDIS_HOST:-}" ] || return 0

    php -r '
        $host = getenv("REDIS_HOST");
        $port = getenv("REDIS_PORT") ?: "6379";
        for ($try = 1; $try <= 60; $try++) {
            $socket = @fsockopen($host, (int) $port, $errno, $errstr, 1);
            if ($socket) {
                fclose($socket);
                exit(0);
            }
            sleep(1);
        }
        fwrite(STDERR, "redis not reachable, giving up\n");
        exit(1);
    '
}

cd "${APP_ROOT}"

if [ "${APP_ENV:-local}" != "production" ] && [ ! -f vendor/autoload.php ]; then
    composer install --no-interaction --prefer-dist --no-progress
fi

# Local convenience only: in production APP_KEY comes from the deployment
# environment and a missing one must fail loudly instead of being invented.
# A checkout the container cannot write to (CI) simply keeps the environment
# variables compose provides instead of a .env file.
#
# A test run never reads a .env: the stack takes its configuration from
# docker/compose.test.yml and phpunit.xml, and both stacks share one checkout, so a
# .env written for the development stack would otherwise point the suite at the
# development schemas. That is how "make test" came to migrate one database and
# query another.
if [ "${APP_ENV:-local}" != "production" ] && [ "${APP_ENV:-local}" != "testing" ] && [ -w . ]; then
    if [ ! -f .env ] && [ -f .env.example ]; then
        cp .env.example .env
    fi

    if [ -f .env ] && ! grep -q '^APP_KEY=base64:' .env; then
        php artisan key:generate --force --no-interaction
    fi
fi

# The production smoke test in "make smoke" boots this image without MariaDB or
# Redis, because /up has to answer on a fresh container. Deployments keep the wait.
if [ "${APP_ENV:-local}" = "production" ]; then
    if [ "${WAIT_FOR_SERVICES:-true}" = "true" ]; then
        wait_for_database
        wait_for_redis
    fi
    php artisan config:cache --no-interaction
    php artisan route:cache --no-interaction
    php artisan view:cache --no-interaction
    php artisan event:cache --no-interaction
    if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
        php artisan migrate --force --no-interaction
    fi
else
    # Migrations only touch MariaDB, so a read-only checkout is fine here.
    wait_for_database
    wait_for_redis
    php artisan migrate --force --no-interaction || echo "entrypoint: migrations skipped" >&2

    # The demo admin: its password is in the README, so the command itself refuses
    # outside local and testing and creates the account only when it is missing.
    php artisan vakproef:dev-admin --no-interaction || echo "entrypoint: demo admin skipped" >&2

    # Filament ships its CSS and JS in the package and publishes them into public/.
    # Without them /admin/login answers 200 and looks like unstyled HTML, which is
    # what a fresh clone used to get until someone read about "make filament".
    if [ ! -f public/css/filament/filament/app.css ] && [ -w public ]; then
        php artisan filament:upgrade --no-interaction || echo "entrypoint: panel assets not published" >&2
    fi
fi

exec "$@"

#!/bin/sh
# Prepares the application before the container's main process starts.
# Shared by dev and prod; behaviour is driven by APP_ENV.
set -eu

APP_ROOT=/var/www/html

wait_for_database() {
    [ "${DB_CONNECTION:-sqlite}" = "mysql" ] || return 0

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

if [ "${APP_ENV:-local}" != "production" ] && [ ! -d vendor ]; then
    composer install --no-interaction --prefer-dist --no-progress
fi

# Local convenience only: in production APP_KEY comes from the deployment
# environment and a missing one must fail loudly instead of being invented.
if [ "${APP_ENV:-local}" != "production" ]; then
    if [ ! -f .env ] && [ -f .env.example ]; then
        cp .env.example .env
    fi

    if [ -f .env ] && ! grep -q '^APP_KEY=base64:' .env; then
        php artisan key:generate --force --no-interaction
    fi
fi

if [ "${APP_ENV:-local}" = "production" ]; then
    wait_for_database
    wait_for_redis
    php artisan config:cache --no-interaction
    php artisan route:cache --no-interaction
    php artisan view:cache --no-interaction
    php artisan event:cache --no-interaction
    if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
        php artisan migrate --force --no-interaction
    fi
else
    wait_for_database
    wait_for_redis
    php artisan migrate --force --no-interaction || echo "entrypoint: migrations skipped" >&2
fi

exec "$@"

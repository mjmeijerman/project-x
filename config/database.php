<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Pdo\Mysql;

return [

    /*
    |--------------------------------------------------------------------------
    | Default Database Connection Name
    |--------------------------------------------------------------------------
    |
    | MariaDB is the only supported server: MySQL speaks its protocol, the image is
    | mariadb:11 everywhere (docker/compose.yml, compose.test.yml, the production
    | compose file), and no suite runs against SQLite. A second driver here would be
    | a second dialect in every migration and a deploy that fails after the tests
    | pass, so the list below is short on purpose and tests/Arch pins it.
    |
    */

    'default' => env('DB_CONNECTION', 'mysql'),

    /*
    |--------------------------------------------------------------------------
    | Database Connections
    |--------------------------------------------------------------------------
    |
    | One database, six connections. Every bounded context keeps its own
    | connection because a deployment may split a context onto its own schema
    | later (ADR-0004: no cross-schema join, no shared Eloquent model); until
    | then each one points at DB_DATABASE, so a fresh checkout gets one schema
    | and one `make migrate` creates all of it.
    |
    */

    'connections' => [

        'mysql' => [
            'driver' => 'mysql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'vakproef'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                Mysql::ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'catalog' => [
            'driver' => 'mysql',
            'host' => env('CATALOG_DB_HOST', env('DB_HOST', '127.0.0.1')),
            'port' => env('CATALOG_DB_PORT', env('DB_PORT', '3306')),
            'database' => env('CATALOG_DB_DATABASE', env('DB_DATABASE', 'vakproef')),
            'username' => env('CATALOG_DB_USERNAME', env('DB_USERNAME', 'root')),
            'password' => env('CATALOG_DB_PASSWORD', env('DB_PASSWORD', '')),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                Mysql::ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'enrollment' => [
            'driver' => 'mysql',
            'host' => env('ENROLLMENT_DB_HOST', env('DB_HOST', '127.0.0.1')),
            'port' => env('ENROLLMENT_DB_PORT', env('DB_PORT', '3306')),
            'database' => env('ENROLLMENT_DB_DATABASE', env('DB_DATABASE', 'vakproef')),
            'username' => env('ENROLLMENT_DB_USERNAME', env('DB_USERNAME', 'root')),
            'password' => env('ENROLLMENT_DB_PASSWORD', env('DB_PASSWORD', '')),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                Mysql::ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        // The shared connection holds what belongs to no bounded context: admin users
        // and the translation overrides (ADR-0005). Same rule as the others: own
        // schema when an instance needs one, no join across it.
        'shared' => [
            'driver' => 'mysql',
            'host' => env('SHARED_DB_HOST', env('DB_HOST', '127.0.0.1')),
            'port' => env('SHARED_DB_PORT', env('DB_PORT', '3306')),
            'database' => env('SHARED_DB_DATABASE', env('DB_DATABASE', 'vakproef')),
            'username' => env('SHARED_DB_USERNAME', env('DB_USERNAME', 'root')),
            'password' => env('SHARED_DB_PASSWORD', env('DB_PASSWORD', '')),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
        ],

        'certification' => [
            'driver' => 'mysql',
            'host' => env('CERTIFICATION_DB_HOST', env('DB_HOST', '127.0.0.1')),
            'port' => env('CERTIFICATION_DB_PORT', env('DB_PORT', '3306')),
            'database' => env('CERTIFICATION_DB_DATABASE', env('DB_DATABASE', 'vakproef')),
            'username' => env('CERTIFICATION_DB_USERNAME', env('DB_USERNAME', 'root')),
            'password' => env('CERTIFICATION_DB_PASSWORD', env('DB_PASSWORD', '')),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                Mysql::ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'trainee' => [
            'driver' => 'mysql',
            'host' => env('TRAINEE_DB_HOST', env('DB_HOST', '127.0.0.1')),
            'port' => env('TRAINEE_DB_PORT', env('DB_PORT', '3306')),
            'database' => env('TRAINEE_DB_DATABASE', env('DB_DATABASE', 'vakproef')),
            'username' => env('TRAINEE_DB_USERNAME', env('DB_USERNAME', 'root')),
            'password' => env('TRAINEE_DB_PASSWORD', env('DB_PASSWORD', '')),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                Mysql::ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Migration Repository Table
    |--------------------------------------------------------------------------
    |
    | This table keeps track of all the migrations that have already run for
    | your application. Using this information, we can determine which of
    | the migrations on disk haven't actually been run on the database.
    |
    */

    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Redis Databases
    |--------------------------------------------------------------------------
    |
    | Redis is an open source, fast, and advanced key-value store that also
    | provides a richer body of commands than a typical key-value system
    | such as Memcached. You may define your connection settings here.
    |
    */

    'redis' => [

        'client' => env('REDIS_CLIENT', 'phpredis'),

        'options' => [
            'cluster' => env('REDIS_CLUSTER', 'redis'),
            'prefix' => env('REDIS_PREFIX', Str::slug((string) env('APP_NAME', 'laravel')).'-database-'),
            'persistent' => env('REDIS_PERSISTENT', false),
        ],

        'default' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

        'cache' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_CACHE_DB', '1'),
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

    ],

];

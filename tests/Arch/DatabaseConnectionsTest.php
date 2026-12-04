<?php

declare(strict_types=1);

/*
 * One server, one database, six connections. This file is the tripwire for the
 * weekend the list grows back.
 *
 * config/database.php used to carry pgsql, sqlsrv and three sqlite blocks, a
 * `'sqlite'` fallback for the default connection and five `DB_DATABASE.'_context'`
 * defaults that created empty schemas nobody connected to. A deploy follows the file,
 * so a second driver is not a harmless unused array: it is a connection someone can
 * select with one environment variable, and then a migration written for MySQL meets
 * a dialect it was never run against.
 *
 * The rules are stated against the source, not against the resolved config array.
 * Laravel 13 merges its own default config underneath this file (Application::
 * shouldMergeFrameworkConfiguration), so the framework's pgsql/sqlsrv/sqlite blocks
 * are in `config('database.connections')` at runtime whatever this file says -
 * asserting on the array would either fail on the framework or pass for the wrong
 * reason. What this file declares is what an instance can be pointed at.
 */

function databaseSource(): string
{
    return (string) file_get_contents(base_path('config/database.php'));
}

/**
 * The connections config/database.php declares, in file order. Only a block whose
 * first key is a driver is a connection; redis has blocks of its own at the same
 * indentation.
 *
 * @return list<string>
 */
function declaredConnections(): array
{
    preg_match_all("/^        '(?<name>[a-z_]+)' => \\[\n            'driver' =>/m", databaseSource(), $matches);

    return array_values($matches['name']);
}

it('declares one connection per context and nothing else', function (): void {
    expect(declaredConnections())->toBe(['mysql', 'catalog', 'enrollment', 'shared', 'certification', 'trainee']);

    // Reading the file caught the list; this catches a block that is the right shape
    // and the wrong driver.
    foreach (declaredConnections() as $name) {
        expect(config('database.connections.'.$name.'.driver'))->toBe('mysql', sprintf('%s is not a MySQL/MariaDB connection', $name));
    }
});

it('carries no driver the stack cannot run', function (): void {
    $source = databaseSource();

    foreach (['sqlite', 'pgsql', 'sqlsrv', 'mariadb', 'sqlserver'] as $driver) {
        expect($source)->not->toContain(sprintf("'%s' => [", $driver))
            ->and($source)->not->toContain(sprintf("'driver' => '%s'", $driver));
    }

    // The old fallback: a missing DB_CONNECTION is a misconfiguration, not a reason
    // to boot SQLite and silently lose the schema.
    expect($source)->toContain("'default' => env('DB_CONNECTION', 'mysql')");
});

it('points every context connection at the one database by default', function (): void {
    $source = databaseSource();

    // Every context: its own override, then DB_DATABASE, then the name the local
    // stack creates. No suffix, so a checkout that writes no .env still gets one
    // schema - the defect this pins was `env('DB_DATABASE').'_trainee'`, which put a
    // development volume's trainee tables in a second database.
    expect($source)->toContain("'database' => env('DB_DATABASE', 'vakproef')");

    foreach (['CATALOG', 'ENROLLMENT', 'CERTIFICATION', 'TRAINEE', 'SHARED'] as $context) {
        expect($source)->toContain(sprintf("'database' => env('%s_DB_DATABASE', env('DB_DATABASE', 'vakproef'))", $context));
    }

    // The suffix form itself: `env(...).'_catalog'` is how a context invented a schema
    // that nothing created.
    expect($source)->not->toContain(").'_");
});

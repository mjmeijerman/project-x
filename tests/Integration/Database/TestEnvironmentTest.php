<?php

declare(strict_types=1);

/*
 * Integration: the suite must never point at the database a developer browses.
 *
 * Two halves keep that true, and this test pins both. `make test` starts the test
 * stack (docker/compose.test.yml, its own compose project, no published ports) with
 * APP_ENV=testing and a vakproef_testing database, and it passes the schema the
 * suites may use as an environment variable; tests/Pest.php refuses to start a test
 * against anything else, so a bare `php artisan test` in the development container
 * fails on the first test instead of migrating the `vakproef` schema.
 *
 * The name is checked as a prefix because a parallel run gives every worker its own
 * database (`vakproef_testing_3`), cloned from `vakproef_testing_template`: a single
 * pinned name would mean eight workers on one schema. What may never happen is a
 * connection aimed at the development database, and that is what the loop asserts -
 * for every connection, not just the default one.
 *
 * The second test pins the other half of the isolation: RefreshDatabase rolls back
 * one connection, the default one, unless it is told which connections to hold, and
 * the contexts write on their own. A test that saved an enrollment used to leave the
 * row behind on the enrollment connection for whatever ran next on that worker.
 */

it('runs in the testing environment', function (): void {
    expect(app()->environment())->toBe('testing');
});

it('runs against a testing database on every connection', function (): void {
    $connections = [];

    foreach (config('database.connections') as $name => $connection) {
        if (($connection['driver'] ?? null) !== 'mysql') {
            continue;
        }

        expect($connection['database'])->toStartWith('vakproef_testing', "connection [{$name}]");
        $connections[$name] = $connection['database'];
    }

    expect($connections)->not->toBeEmpty()
        ->and(DB::connection()->getDatabaseName())->toBe((string) config('database.connections.mysql.database'));
});

it('holds a transaction open on every connection a test can write to', function (): void {
    $levels = [];

    foreach (config('database.connections') as $name => $connection) {
        if (! in_array($connection['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            continue;
        }

        $levels[$name] = DB::connection($name)->transactionLevel();
    }

    expect($levels)->not->toBeEmpty();

    foreach ($levels as $name => $level) {
        expect($level)->toBeGreaterThan(0, "connection [{$name}] is outside the transaction");
    }
});

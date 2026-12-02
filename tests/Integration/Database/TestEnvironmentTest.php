<?php

declare(strict_types=1);

/*
 * Integration: the suite must never point at the database a developer browses.
 *
 * Two halves keep that true, and this test pins both: `make test` starts the test
 * stack (docker/compose.test.yml, its own compose project, no published ports)
 * with APP_ENV=testing and DB_DATABASE=credentia_testing, and phpunit.xml forces
 * the same values so a bare `php artisan test` in the development container
 * cannot reach the `credentia` schema either. If one half drifts back to the
 * development database, this fails before another test writes to it.
 */

it('runs in the testing environment', function (): void {
    expect(app()->environment())->toBe('testing');
});

it('runs against the testing database, not the development one', function (): void {
    $connection = DB::connection();

    expect(config('database.connections.mysql.database'))->toBe('credentia_testing')
        ->and($connection->getDatabaseName())->toBe('credentia_testing');
});

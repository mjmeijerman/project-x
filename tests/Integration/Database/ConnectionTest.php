<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Integration: everything that needs a real MariaDB. RefreshDatabase migrates
 * the credentia_testing database once per run and wraps each test in a
 * transaction.
 */

it('connects to mariadb', function (): void {
    $statement = DB::connection()->getPdo()->query('select version()');
    $version = $statement === false ? '' : (string) $statement->fetchColumn();

    expect(DB::connection()->getDriverName())->toBe('mysql')
        ->and($version)->toContain('MariaDB');
});

it('ran the framework migrations', function (): void {
    expect(Schema::hasTable('users'))->toBeTrue()
        ->and(Schema::hasTable('migrations'))->toBeTrue()
        ->and(Schema::hasTable('jobs'))->toBeTrue();
});

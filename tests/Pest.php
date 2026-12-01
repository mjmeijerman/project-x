<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test suites
|--------------------------------------------------------------------------
|
| Unit        pure PHP, no Laravel bootstrap, no database
| Integration repositories, mappers, outbox, migrations (real MariaDB)
| Functional  HTTP endpoints: status codes, validation, auth
| Arch        layer boundaries, enforced on every run
|
*/

uses(TestCase::class)->in('Functional', 'Integration', 'Arch');
uses(RefreshDatabase::class)->in('Integration');

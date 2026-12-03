<?php

declare(strict_types=1);

/*
 * The schema list lives in two places that have to agree: docker/mariadb-init.sql
 * (what a fresh volume creates, and what `make schemas` replays onto a volume that
 * already exists) and config/database.php (what each bounded context connects to).
 *
 * Adding a context that touches only one of the two is a stack that cannot migrate:
 * `make migrate` answers "Unknown database", and the developer is told the loop is
 * idempotent while it is not. That is the defect this file pins, cheaply, with no
 * database: read both files, derive the connections, and compare.
 */

/**
 * The database a compose stack's MariaDB creates on its own, from the stack's file.
 */
function composeDatabase(string $file): string
{
    $contents = file_get_contents(base_path($file));

    if ($contents === false || preg_match('/^\s+MARIADB_DATABASE:\s*(\S+)\s*$/m', $contents, $match) !== 1) {
        throw new RuntimeException(sprintf('%s does not name MARIADB_DATABASE', $file));
    }

    return $match[1];
}

/**
 * Every connection in config/database.php that carries a database of its own, as the
 * suffix its *_DB_DATABASE variable defaults to on top of DB_DATABASE. The shared
 * connection defaults to DB_DATABASE itself, which is why it maps to no suffix.
 *
 * @return list<string>
 */
function configuredSuffixes(): array
{
    $sources = [
        'config/database.php',
        'config/shared.php',
    ];

    $suffixes = [];

    foreach ($sources as $source) {
        $path = base_path($source);

        if (! is_file($path)) {
            continue;
        }

        $contents = (string) file_get_contents($path);

        preg_match_all("/env\('[A-Z_]+_DB_DATABASE', env\('DB_DATABASE', 'laravel'\)\\.'_(?<suffix>[a-z_]+)'\\)/", $contents, $matches);

        foreach ($matches['suffix'] as $suffix) {
            $suffixes[] = $suffix;
        }
    }

    return array_values(array_unique($suffixes));
}

/**
 * Every schema docker/mariadb-init.sql creates, in file order.
 *
 * @return list<string>
 */
function initSchemas(): array
{
    $contents = (string) file_get_contents(base_path('docker/mariadb-init.sql'));

    preg_match_all('/CREATE DATABASE(?: IF NOT EXISTS)? `(?<name>[a-z0-9_]+)`/', $contents, $matches);

    return array_values(array_unique($matches['name']));
}

it('creates every schema a context can connect to, for both stacks', function (): void {
    $suffixes = configuredSuffixes();

    // A config file that grew a context without a suffix would make this test pass by
    // checking less than nothing.
    expect($suffixes)->not->toBeEmpty()
        ->and($suffixes)->toContain('catalog', 'enrollment', 'certification', 'trainee');

    $created = initSchemas();
    $expected = [];

    foreach ([composeDatabase('docker/compose.yml'), composeDatabase('docker/compose.test.yml')] as $database) {
        $expected[] = $database;

        foreach ($suffixes as $suffix) {
            $expected[] = $database.'_'.$suffix;
        }
    }

    foreach (array_unique($expected) as $schema) {
        expect($created)->toContain($schema);
    }
});

it('is idempotent on a volume that already exists', function (): void {
    $contents = (string) file_get_contents(base_path('docker/mariadb-init.sql'));

    // `make schemas` replays this file onto a live volume, so the only shape that is
    // safe is "create if it is not there": anything else fails the second run or,
    // worse, empties a schema that predates a context.
    preg_match_all('/^CREATE DATABASE(?<if_not_exists> IF NOT EXISTS)? /m', $contents, $matches);

    expect($matches['if_not_exists'])->each->toBe(' IF NOT EXISTS');

    expect($contents)->not->toContain('DROP DATABASE');
});

it('grants the application user every schema it creates', function (): void {
    $contents = (string) file_get_contents(base_path('docker/mariadb-init.sql'));

    // The wildcard is load-bearing: a schema added by a future context has to be
    // reachable without editing the grant as well.
    expect($contents)->toContain("GRANT ALL PRIVILEGES ON `vakproef%`.* TO 'vakproef'@'%';");
});

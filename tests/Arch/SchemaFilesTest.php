<?php

declare(strict_types=1);

/*
 * The schema list lives in two places that have to agree: docker/mariadb-init.sql
 * (what a fresh volume creates, and what `make schemas` replays onto a volume that
 * already exists) and config/database.php (what each bounded context connects to).
 *
 * Since the contexts share one database, "agree" means something narrower than it
 * used to: the file creates exactly the schemas the stack names - the development
 * database and the suites' - and no suffixed twin per context. A future split has to
 * be declared in both places on purpose, and the pair of files is cheap to read with
 * no database at all.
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
 * Every schema docker/mariadb-init.sql creates, unique and sorted.
 *
 * @return list<string>
 */
function initSchemas(): array
{
    $contents = (string) file_get_contents(base_path('docker/mariadb-init.sql'));

    preg_match_all('/CREATE DATABASE(?: IF NOT EXISTS)? `(?<name>[a-z0-9_]+)`/', $contents, $matches);

    $schemas = array_values(array_unique($matches['name']));
    sort($schemas);

    return $schemas;
}

it('creates exactly the schemas the two stacks name, and no twin per context', function (): void {
    $expected = [composeDatabase('docker/compose.yml'), composeDatabase('docker/compose.test.yml')];
    sort($expected);

    // Equality, not "contains": the defect this replaced was five empty schemas that
    // nothing connected to, created because the config derived their names.
    expect(initSchemas())->toBe($expected);

    // The suffixed twins are the shape that defect took. Naming one here again is a
    // decision, and it starts by deleting this expectation.
    foreach (initSchemas() as $schema) {
        expect($schema)->not->toMatch('/_(catalog|enrollment|certification|trainee|shared)$/');
    }
});

it('is idempotent on a volume that already exists', function (): void {
    $contents = (string) file_get_contents(base_path('docker/mariadb-init.sql'));

    // `make schemas` replays this file onto a live volume, so the only shape that is
    // safe is "create if it is not there": anything else fails the second run or,
    // worse, empties a schema that a developer still has data in.
    preg_match_all('/^CREATE DATABASE(?<if_not_exists> IF NOT EXISTS)? /m', $contents, $matches);

    expect($matches['if_not_exists'])->not->toBeEmpty()
        ->and($matches['if_not_exists'])->each->toBe(' IF NOT EXISTS');

    expect($contents)->not->toContain('DROP DATABASE');
    expect($contents)->not->toContain('DROP SCHEMA');
});

it('grants the application user every schema it creates', function (): void {
    $contents = (string) file_get_contents(base_path('docker/mariadb-init.sql'));

    // The wildcard is load-bearing: a schema added by a future split has to be
    // reachable without editing the grant as well.
    expect($contents)->toContain("GRANT ALL PRIVILEGES ON `vakproef%`.* TO 'vakproef'@'%';");
});

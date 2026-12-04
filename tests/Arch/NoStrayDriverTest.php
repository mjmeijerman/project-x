<?php

declare(strict_types=1);

/*
 * One database, one driver, no second fallback.
 *
 * PR #28 deleted pgsql, sqlsrv and the sqlite blocks from config/database.php, so the
 * application can only be pointed at MariaDB. Two fallbacks survived outside that file:
 * config/queue.php still read env('DB_CONNECTION', 'sqlite') and docker/entrypoint.sh
 * still read ${DB_CONNECTION:-sqlite}. Both were unreachable only because .env always
 * sets the variable - one missing line and the queue writes to a file inside the
 * container, the workers go quiet, and nothing logs an error.
 *
 * This file is the tripwire for the third one. It reads the source, not the resolved
 * arrays: Laravel merges the framework's own connections underneath this file at
 * runtime, so a stray default hides there whether or not the app ever loads it.
 *
 * `sqlite`, `sqlite3`, `pgsql` and `sqlsrv` may still be *named* in a comment that says
 * they are unsupported - "MariaDB is the only supported server", "no suite runs against
 * SQLite" - because that is how the next person learns why the block is gone. Anywhere
 * else, in config/ or docker/, they are the bug this test exists to catch.
 */

/** The driver `.env.example` selects: the one and only supported one. */
function strayDriverExpected(): string
{
    preg_match('/^DB_CONNECTION=(?<driver>[a-z0-9_]+)\s*$/m', (string) file_get_contents(base_path('.env.example')), $matches);

    $selected = $matches['driver'] ?? '';

    if ($selected === '') {
        throw new RuntimeException('.env.example no longer selects a default connection');
    }

    return $selected;
}

/**
 * Every file under config/ and docker/, keyed by the path a failure names.
 *
 * @return array<string, string>
 */
function strayDriverFiles(): array
{
    $files = [];

    foreach (['config', 'docker'] as $directory) {
        $root = base_path($directory);
        $walker = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

        foreach ($walker as $file) {
            if ($file->isFile()) {
                $files[str_replace(base_path().'/', '', $file->getPathname())] = (string) file_get_contents($file->getPathname());
            }
        }
    }

    ksort($files);

    return $files;
}

/** The 1-based line an offset sits on, for a failure message that points at it. */
function strayDriverLine(string $source, int $offset): int
{
    return substr_count(substr($source, 0, $offset), "\n") + 1;
}

it('serves no fallback connection other than the one .env.example selects', function (): void {
    $expected = strayDriverExpected();

    // The shapes a fallback takes: an env() default, a ${VAR:-...} expansion, a compose
    // value for DB_CONNECTION. Any variable may carry it - `env('DB_QUEUE_CONNECTION',
    // 'sqlite')` was one of them - so the check is on the literal in a default position,
    // not on the variable's name.
    $patterns = [
        "/env\(\\s*'[A-Z0-9_]+'\\s*,\\s*'(?<driver>[a-z0-9_]+)'\\s*\\)/",
        '/\\$\\{[A-Z0-9_]+:-(?<driver>[a-z0-9_]+)\\}/',
        '/^DB_CONNECTION\\s*[:=]\\s*(?<driver>[a-z0-9_]+)\\s*$/m',
    ];

    $drivers = ['sqlite3', 'sqlite', 'pgsql', 'sqlsrv', 'mysql', 'mariadb'];

    $offenders = [];

    foreach (strayDriverFiles() as $path => $source) {
        foreach ($patterns as $pattern) {
            preg_match_all($pattern, $source, $matches, PREG_OFFSET_CAPTURE);

            foreach ($matches['driver'] as [$driver, $offset]) {
                if (! in_array(strtolower($driver), $drivers, true)) {
                    continue;
                }

                if (strtolower($driver) !== $expected) {
                    $offenders[] = sprintf('%s:%d serves %s as a default', $path, strayDriverLine($source, $offset), $driver);
                }
            }
        }
    }

    expect($offenders)->toBe([], sprintf(
        "%s is the only supported driver (.env.example). A second fallback boots a driver the image cannot speak:\n%s",
        $expected,
        implode("\n", $offenders),
    ));
});

it('names an unsupported driver only inside a comment that says so', function (): void {
    $offenders = [];

    foreach (strayDriverFiles() as $path => $source) {
        // The docblocks, so a mention can be told apart from a value the code reads.
        preg_match_all('#/\*.*?\*/#s', $source, $blocks, PREG_OFFSET_CAPTURE);

        $documented = [];

        foreach ($blocks[0] as [$block, $offset]) {
            if (preg_match('/only supported|unsupported|not supported/i', $block) === 1) {
                $documented[] = [$offset, $offset + strlen($block)];
            }
        }

        preg_match_all('/\b(sqlite3|sqlite|pgsql|sqlsrv)\b/i', $source, $hits, PREG_OFFSET_CAPTURE);

        foreach ($hits[0] as [$word, $offset]) {
            $inside = false;

            foreach ($documented as [$start, $end]) {
                if ($offset >= $start && $offset < $end) {
                    $inside = true;
                }
            }

            if (! $inside) {
                $offenders[] = sprintf('%s:%d mentions %s outside a docblock that calls it unsupported', $path, strayDriverLine($source, $offset), $word);
            }
        }
    }

    expect($offenders)->toBe([], "Only MariaDB is supported:\n".implode("\n", $offenders));
});

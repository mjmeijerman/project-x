<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

/*
 * A fence around the product's name.
 *
 * The product is Vakproef, everywhere: the PHP namespace, the database schemas, the
 * compose projects, the artisan command prefix, the hostnames and the prose. A name
 * that comes back one file at a time is worse than either name, because the
 * repository then says two things at once and nobody knows which one is true.
 *
 * So the rule is absolute and mechanical: the previous name may not appear anywhere
 * in the tracked tree, in any casing, and the new name may not appear in a spelling
 * nobody chose - a capital P after the K, all caps, or a trailing underscore, which
 * is how a half-finished rename tends to spell it. The failure names the path, the
 * line number and the line. There is no allowlist, because an allowlist is exactly
 * the hole this test exists to close.
 *
 * Every needle is assembled from parts: a guard that greps for a string it contains
 * itself would be red forever, and "skip my own file" is an allowlist wearing a
 * different hat.
 *
 * The built production image is checked too, by docker/smoke-prod.sh, which greps
 * inside vakproef/app:prod. This test only ever sees the checkout; the image is what
 * ships.
 */

$legacyNeedle = 'creden'.'tia';

/** @var array<int, string> $wrongSpellings */
$wrongSpellings = ['Vak'.'Proef', strtoupper('vak'.'proef'), 'Vakproef'.'_'];

/**
 * Every tracked file, minus the trees that are not source: git's own data, the two
 * dependency directories, the runtime storage directory and any worktree inside the
 * checkout.
 *
 * @return array<int, string> paths relative to the repository root
 */
$trackedFiles = static function (): array {
    $process = new Process(['git', 'ls-files', '-z'], base_path());
    $process->run();

    expect($process->isSuccessful())->toBeTrue(
        'git ls-files failed, so the name of the product cannot be checked: '.$process->getErrorOutput()
    );

    $skipped = ['.git/', 'vendor/', 'node_modules/', 'storage/', '.worktrees/'];

    $paths = array_filter(
        explode("\0", $process->getOutput()),
        static function (string $path) use ($skipped): bool {
            if ($path === '' || ! is_file(base_path($path))) {
                return false;
            }

            foreach ($skipped as $prefix) {
                if (str_starts_with($path, $prefix)) {
                    return false;
                }
            }

            return true;
        },
    );

    return array_values($paths);
};

it('carries no other name than Vakproef', function () use ($legacyNeedle, $trackedFiles): void {
    $offenders = [];

    foreach ($trackedFiles() as $path) {
        $contents = (string) file_get_contents(base_path($path));

        // A binary file holds no prose, and strtolower() over one is meaningless.
        if (str_contains($contents, "\0")) {
            continue;
        }

        foreach (preg_split('/\R/', $contents) ?: [] as $index => $line) {
            if (str_contains(strtolower($line), $legacyNeedle)) {
                $offenders[] = $path.':'.($index + 1).': '.trim($line);
            }
        }
    }

    expect($offenders)->toBe([], "The product's previous name is back:\n".implode("\n", $offenders));
});

it('never spells Vakproef in a form nobody chose', function () use ($trackedFiles, $wrongSpellings): void {
    $offenders = [];

    foreach ($trackedFiles() as $path) {
        $contents = (string) file_get_contents(base_path($path));

        if (str_contains($contents, "\0")) {
            continue;
        }

        foreach (preg_split('/\R/', $contents) ?: [] as $index => $line) {
            foreach ($wrongSpellings as $spelling) {
                if (str_contains($line, $spelling)) {
                    $offenders[] = $path.':'.($index + 1).': '.trim($line);

                    break;
                }
            }
        }
    }

    expect($offenders)->toBe([], "A spelling nobody chose is in the tree:\n".implode("\n", $offenders));
});

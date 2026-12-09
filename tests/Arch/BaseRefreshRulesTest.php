<?php

declare(strict_types=1);

/*
 * The apt layer is allowed to go stale, once a week, and never for longer.
 *
 * The failure this pins was measured on PR #95, run 48390343280: `make cve` went red with
 * "1 fixable HIGH (budget 0)", CVE-2026-136270 libc-bin 2.41-12+deb13u5 -> 2.41-12+deb13u6.
 * docker/Dockerfile:18-24 already ran `apt-get upgrade -y`, and ci.yml restored
 * `cache-from: type=gha,scope=prod`, so the apt layer was a cache hit: it never re-ran,
 * and every pull request - main included - shipped whatever Debian's point release froze
 * while a fix was already published. A gate that is red on every pull request is a gate
 * somebody switches off.
 *
 * The fix is a cache key, not a bigger hammer: `ARG DEBIAN_REFRESH` is referenced in the
 * upgrade RUN, so its value is part of that layer's key, and ci.yml overrides it with the
 * ISO week. Nothing else may be invalidated - composer and npm layers stay cached, which
 * is why the argument must be referenced in the apt RUN and nowhere else.
 *
 * What this does not prove: it reads two files. It cannot know that BuildKit folds ARG
 * values into a RUN's cache key (that is measured by a real build in the report, not
 * here), that the workflow's `date` step runs before the builds, or that GitHub's cache
 * service honours any of it.
 */

/**
 * A shipped file as text, comments removed.
 *
 * These are rules about configuration, and this repository explains itself in prose: a
 * sentence describing the argument must neither satisfy nor break a check on it.
 */
function baseRefreshConfig(string $path): string
{
    $contents = file_get_contents(base_path($path));

    if ($contents === false) {
        throw new RuntimeException(sprintf('%s cannot be read', $path));
    }

    return (string) preg_replace('/^[ \t]*#.*$/m', '', $contents);
}

/**
 * The Dockerfile's lines, without the comment lines, as a list.
 *
 * @return list<string>
 */
function baseRefreshLines(): array
{
    return array_values(array_filter(
        explode("\n", baseRefreshConfig('docker/Dockerfile')),
        static fn (string $line): bool => trim($line) !== '',
    ));
}

it('declares the refresh argument before the apt upgrade, and uses it in that RUN', function (): void {
    $lines = baseRefreshLines();

    $arg = null;
    $upgrade = null;

    foreach ($lines as $index => $line) {
        if ($arg === null && preg_match('/^ARG DEBIAN_REFRESH=(?P<default>\S+)$/', $line) === 1) {
            $arg = $index;
        }

        if ($upgrade === null && str_contains($line, 'apt-get upgrade')) {
            $upgrade = $index;
        }
    }

    // A default is what keeps a plain `docker build` - and a laptop `make image` - working
    // without knowing about the argument at all.
    if ($arg === null) {
        throw new RuntimeException('docker/Dockerfile no longer declares ARG DEBIAN_REFRESH=<default>');
    }

    if ($upgrade === null) {
        throw new RuntimeException('docker/Dockerfile no longer upgrades the Debian packages');
    }

    expect($arg)->toBeLessThan($upgrade);

    // The line that opens the RUN the upgrade lives in: the argument has to appear inside
    // it, because that is the command text BuildKit hashes for the layer's cache key.
    $runStart = null;

    for ($index = $upgrade; $index >= 0; $index--) {
        if (str_starts_with($lines[$index], 'RUN ')) {
            $runStart = $index;
            break;
        }
    }

    if ($runStart === null) {
        throw new RuntimeException('the apt-get upgrade is not inside a RUN');
    }

    $run = implode("\n", array_slice($lines, $runStart, $upgrade - $runStart + 1));

    expect($run)->toContain('${DEBIAN_REFRESH}');

    // One argument, one RUN: a second reference would make the cache key of a later layer
    // depend on the week as well, and the point is that only the apt layer goes cold.
    expect(substr_count(baseRefreshConfig('docker/Dockerfile'), '${DEBIAN_REFRESH}'))->toBe(1);
});

it('passes the ISO week as the argument to every image CI builds', function (): void {
    $ci = baseRefreshConfig('.github/workflows/ci.yml');

    // One job per row of this list, each with its own `date` step: a job's `env:` cannot
    // run a command, and quality, tests and browser do not `needs:` image, so an output
    // could not travel to them either.
    $jobs = preg_split('/^ {2}[a-z][a-z0-9-]*:$/m', $ci, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $builders = 0;

    foreach ($jobs as $job) {
        if (! str_contains($job, 'uses: docker/build-push-action')) {
            continue;
        }

        $builders++;

        // Weekly, from the ISO week. `github.run_id` here would make every build a cold
        // one; a fixed string would make the gate red forever.
        expect($job)
            ->toContain('date -u +%G-W%V')
            ->toContain('DEBIAN_REFRESH=${{ steps.refresh.outputs.week }}');
    }

    expect($builders)->toBe(4);

    // Both targets, because both cache scopes were the reason the layer never re-ran:
    // the dev image is what the suites run in, the prod image is what the gate scans.
    expect(substr_count($ci, 'target: dev'))->toBe(4)
        ->and(substr_count($ci, 'target: prod'))->toBe(2)
        ->and(substr_count($ci, 'DEBIAN_REFRESH=${{ steps.refresh.outputs.week }}'))->toBe(6);
});

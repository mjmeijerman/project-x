<?php

declare(strict_types=1);

/*
 * The browser journey's version lives in four files, and a half bump is a browser that
 * cannot start.
 *
 * The failure this pins was PR #83: the Playwright base image moved and the
 * `npm install @playwright/test@...` line did not, so the library asked for browsers that
 * were not in the image and every spec died on
 * `Executable doesn't exist at /ms-playwright/chromium_headless_shell-1194/...`. Nobody
 * learns that from a diff: the image builds, the container starts, and the error arrives
 * nine specs into a browser job that has already spent its minutes.
 *
 * Four copies, not one, because each file needs the value where it is used: the image tag
 * is the base the layer above installs into (`docker/e2e.Dockerfile`), the library version
 * has to be that base's own version (same file, hence the header paragraph explaining it),
 * the Makefile builds and inspects one tag (`E2E_IMAGE`), and the test stack runs that tag
 * (`docker/compose.test.yml`, service `e2e`). A Dependabot pull request can move one of
 * them; nothing outside this file can see the other three.
 *
 * What this does not prove: it reads text. It cannot know that the tag exists in the
 * registry, that MCR's image carries the browser build the library expects, or that a spec
 * then runs - `make e2e` on a rebuilt image is the only proof of that, and it is in the
 * report. What it does prove is that the four numbers are one number.
 */

/**
 * A shipped file as text, with its full-line `#` comments removed.
 *
 * A rule about configuration must not be satisfied, or broken, by a sentence describing
 * it: docker/e2e.Dockerfile explains the pin it sits next to, and the Makefile explains
 * its target in prose.
 */
function browserJourneyPinFile(string $path): string
{
    $full = dirname(__DIR__, 2).'/'.$path;

    if (! is_file($full)) {
        throw new RuntimeException(sprintf('missing file: %s', $path));
    }

    $contents = (string) file_get_contents($full);

    return (string) preg_replace('/^[ \t]*#.*$/m', '', $contents);
}

/**
 * The version the named pattern captures out of a file, which must match exactly once.
 */
function browserJourneyPinVersion(string $path, string $pattern): string
{
    $matches = [];

    if (preg_match($pattern, browserJourneyPinFile($path), $matches) !== 1) {
        throw new RuntimeException(sprintf('%s no longer matches %s', $path, $pattern));
    }

    return $matches['version'];
}

it('names one Playwright version in every place that pins it', function (): void {
    $pins = [
        'docker/e2e.Dockerfile base image' => browserJourneyPinVersion(
            'docker/e2e.Dockerfile',
            '/^FROM mcr\.microsoft\.com\/playwright:v(?<version>\d+\.\d+\.\d+)-noble$/m',
        ),
        'docker/e2e.Dockerfile installed library' => browserJourneyPinVersion(
            'docker/e2e.Dockerfile',
            '/@playwright\/test@(?<version>\d+\.\d+\.\d+)/',
        ),
        'Makefile E2E_IMAGE' => browserJourneyPinVersion(
            'Makefile',
            '/^E2E_IMAGE := vakproef\/e2e:(?<version>\d+\.\d+\.\d+)$/m',
        ),
        'docker/compose.test.yml e2e image' => browserJourneyPinVersion(
            'docker/compose.test.yml',
            '/^ {4}image: vakproef\/e2e:(?<version>\d+\.\d+\.\d+)$/m',
        ),
    ];

    $versions = array_values(array_unique($pins));

    expect($versions)->toHaveCount(
        1,
        'the Playwright pins disagree: '.implode(', ', array_map(
            static fn (string $where, string $version): string => $where.' = '.$version,
            array_keys($pins),
            $pins,
        )),
    );
});

it('keeps the e2e image tag in no fourth place nobody checks', function (): void {
    // A tag copied into a new compose file or a script is the next half bump: the journey
    // then runs an image nothing builds. Every mention of the tag outside the three files
    // above fails here instead of in the browser job.
    $scanned = 0;

    $files = array_merge(
        glob(dirname(__DIR__, 2).'/docker/*') ?: [],
        [dirname(__DIR__, 2).'/Makefile'],
        glob(dirname(__DIR__, 2).'/.github/workflows/*.yml') ?: [],
        glob(dirname(__DIR__, 2).'/scripts/*') ?: [],
    );

    foreach ($files as $file) {
        if (! is_file($file)) {
            continue;
        }

        $relative = substr($file, strlen(dirname(__DIR__, 2)) + 1);

        if (in_array($relative, ['Makefile', 'docker/compose.test.yml', 'docker/e2e.Dockerfile'], true)) {
            continue;
        }

        $scanned++;

        foreach (explode("\n", browserJourneyPinFile($relative)) as $number => $line) {
            if (str_contains($line, 'vakproef/e2e:')) {
                $this->fail(sprintf(
                    '%s:%d pins the e2e image tag outside the three places this test reads: %s',
                    $relative,
                    $number + 1,
                    trim($line),
                ));
            }
        }
    }

    // A glob that found nothing would pass this test without reading anything.
    expect($scanned)->toBeGreaterThan(5);
});

<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

/*
 * A fence around the product's name.
 *
 * The product is Vakproef, everywhere: the PHP namespace, the database schemas, the
 * compose projects, the artisan command prefix, the hostnames and the prose. A name
 * that comes back one file at a time is worse than either name, because the
 * repository then says two things at once and nobody knows which one is true.
 *
 * So the rule is absolute and mechanical: the previous name may not appear anywhere
 * in the tree, in any casing, and the new name may not appear in a spelling nobody
 * chose - a capital P after the K, all caps, or a trailing underscore, which is how
 * a half-finished rename tends to spell it. The failure names the path, the line
 * number and the line. There is no allowlist, because an allowlist is exactly the
 * hole this test exists to close.
 *
 * Every needle is assembled from parts: a guard that greps for a string it contains
 * itself would be red forever, and "skip my own file" is an allowlist wearing a
 * different hat.
 *
 * The repository's own identifier is fenced here too, in the second half of this file: the
 * GitHub slug, the GHCR package, the compose projects and the OCI label carried the old name
 * as well, and a link to a redirect, an image nobody pushes and a `gh api` call against a name
 * that no longer answers are the same kind of half-finished rename.
 *
 * The walk is a filesystem walk and not `git ls-files`, on purpose: this suite runs
 * in a container that is handed the checkout without its `.git`, and an untracked
 * file is a file that ships just the same.
 *
 * The built production image is checked too, by docker/smoke-prod.sh, which greps
 * inside vakproef/app:prod. This test only ever sees the checkout.
 */

/*
 * The previous name, matched as a whole word and not as a prefix.
 *
 * Eight of its nine letters begin "credential" and "credentials", which are ordinary
 * English words in an ordinary comment about a key, a token or an ssh login. A guard
 * that greps for the substring matches those, and the third time it did, the honest fix
 * was here: a letter on either side makes it a different word, so "credential" and
 * "credentials" are not the name - while the name itself is still caught everywhere it
 * hides, because an underscore, a dot, a backslash, a slash and a line end are not
 * letters.
 *
 * Assembled from two halves, like the spelling needles below, so this file cannot trip
 * its own guard.
 */
$legacyName = 'creden'.'tia';
$legacyPattern = '/(?<![A-Za-z])'.$legacyName.'(?![A-Za-z])/i';

/**
 * Whether one line carries the previous name, by the rule above.
 */
$carriesLegacyName = static function (string $line) use ($legacyPattern): bool {
    return preg_match($legacyPattern, $line) === 1;
};

/*
 * The repository identifier, which is a different thing from the product's name.
 *
 * The checkout, the GitHub slug, the GHCR package, the compose project and the OCI label were
 * spelled after the old name and are spelled after the new one now. It fails differently from
 * the product needle above: a product name left behind is a half-finished rename of everything,
 * while a repository identifier left behind is an image path that pulls a package nothing pushes
 * to any more, an `gh api` call against a name that only ever redirects, or a log tail that
 * attaches to a compose project that does not exist. It had two shapes - a dash in a checkout
 * path and an underscore wherever a name had to be one token - so both are caught.
 *
 * Assembled from parts for the same reason as the needle above: this file is scanned by the
 * guard it defines.
 */
$repositoryName = 'pro'.'ject'.'[-_]x';
$repositoryPattern = '/(?<![A-Za-z])'.$repositoryName.'(?![A-Za-z])/i';

/**
 * Whether one line still names the repository by its previous name, by the rule above.
 */
$carriesRepositoryName = static function (string $line) use ($repositoryPattern): bool {
    return preg_match($repositoryPattern, $line) === 1;
};

/** @var array<int, string> $wrongSpellings */
$wrongSpellings = ['Vak'.'Proef', strtoupper('vak'.'proef'), 'Vakproef'.'_'];

/**
 * Every file in the tree, minus what is not source:
 *
 *  - .git, vendor, node_modules, storage and .worktrees: git's own data, the two
 *    dependency directories, the runtime directory and any worktree cut inside the
 *    checkout;
 *  - .memory: the harness's own transcript scratch, git-ignored by a global rule and never
 *    committed, which quotes both old names in sentences about the rename itself;
 *  - the generated frontend output (the Vite bundle, Filament's published CSS/JS and
 *    fonts): it is a build product with third-party code in it, it is git-ignored,
 *    and the prod image grep in docker/smoke-prod.sh covers what ships from it.
 *
 * @return array<int, string> paths relative to the repository root
 */
$files = static function (): array {
    $finder = Finder::create()
        ->files()
        ->in(base_path())
        ->exclude(['.git', 'vendor', 'node_modules', 'storage', '.worktrees', '.memory'])
        ->notPath([
            '#^public/(build|js/filament|css/filament|fonts)/#',
            '#^public/(hot|fonts-manifest\.dev\.json)$#',
        ])
        ->ignoreVCS(false)
        ->ignoreDotFiles(false);

    $paths = [];

    foreach ($finder as $file) {
        $path = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());

        // A binary file holds no prose, and case folding over one is meaningless.
        if (str_contains((string) file_get_contents($file->getPathname()), "\0")) {
            continue;
        }

        $paths[] = $path;
    }

    sort($paths);

    return $paths;
};

it('carries no other name than Vakproef', function () use ($files, $carriesLegacyName): void {
    $offenders = [];

    foreach ($files() as $path) {
        $contents = (string) file_get_contents(base_path($path));

        foreach (preg_split('/\R/', $contents) ?: [] as $index => $line) {
            if ($carriesLegacyName($line)) {
                $offenders[] = $path.':'.($index + 1).': '.trim($line);
            }
        }
    }

    expect($offenders)->toBe([], "The product's previous name is back:\n".implode("\n", $offenders));
});

/*
 * The guard's own test, in both directions: a rule that only ever says no is a rule that
 * gets rewritten around. "credential" is the case that failed three times, and the name
 * in a namespace, a schema prefix, a hostname and in capitals is what must still fail.
 */
it('tells the previous name from the English word that starts with it', function () use ($carriesLegacyName, $legacyName): void {
    // The name itself, never spelled out here: this file is scanned by the guard it
    // defines, and a word that is the needle cannot be the example either.
    $name = $legacyName;

    // Not the name: the letters continue, and this is a sentence about a key.
    expect($carriesLegacyName('a credential cannot deploy the other instance'))->toBeFalse()
        ->and($carriesLegacyName('both credentials live in their own environment'))->toBeFalse()
        ->and($carriesLegacyName('CREDENTIALS are rotated per customer'))->toBeFalse()
        ->and($carriesLegacyName('the credentialled service account'))->toBeFalse()
        // The name: every shape a half-finished rename leaves behind.
        ->and($carriesLegacyName('namespace '.ucfirst($name).'\Domain;'))->toBeTrue()
        ->and($carriesLegacyName($name.'_domain.identity'))->toBeTrue()
        ->and($carriesLegacyName('https://'.$name.'.example.test/up'))->toBeTrue()
        ->and($carriesLegacyName(strtoupper($name)))->toBeTrue()
        ->and($carriesLegacyName('the '.$name.' database'))->toBeTrue();
});

it('names the repository as it is named now, and not as it was', function () use ($files, $carriesRepositoryName): void {
    $offenders = [];

    foreach ($files() as $path) {
        $contents = (string) file_get_contents(base_path($path));

        foreach (preg_split('/\R/', $contents) ?: [] as $index => $line) {
            if ($carriesRepositoryName($line)) {
                $offenders[] = $path.':'.($index + 1).': '.trim($line);
            }
        }
    }

    expect($offenders)->toBe([], "The repository's previous name is back:\n".implode("\n", $offenders));
});

/*
 * The repository guard's own test, in both directions: "project" is an ordinary English word in
 * a sentence about the work, and the old name is a claim about where an image, a checkout or an
 * API call points. A guard that cannot tell them apart gets disabled the first time a lesson
 * says "the project".
 */
it('tells the repository\'s old name from the plain word', function () use ($carriesRepositoryName): void {
    $name = 'pro'.'ject'.'-'.'x';

    expect($carriesRepositoryName('a project holds lessons, a catalog holds courses'))->toBeFalse()
        ->and($carriesRepositoryName('both projects run one image'))->toBeFalse()
        ->and($carriesRepositoryName('the projection is not a name'))->toBeFalse()
        ->and($carriesRepositoryName('a subproject of the platform'))->toBeFalse()
        // The name: an image path, a checkout path, a compose project and the other spelling.
        ->and($carriesRepositoryName('ghcr.io/mjmeijerman/'.$name.'/app:abc123'))->toBeTrue()
        ->and($carriesRepositoryName('/home/mark/projects/'.$name.'/docs/runbook.md'))->toBeTrue()
        ->and($carriesRepositoryName('vakproef-'.$name.'-test'))->toBeTrue()
        ->and($carriesRepositoryName('pro'.'ject'.'_x'))->toBeTrue()
        ->and($carriesRepositoryName(strtoupper($name)))->toBeTrue();
});

it('never spells Vakproef in a form nobody chose', function () use ($files, $wrongSpellings): void {
    $offenders = [];

    foreach ($files() as $path) {
        $contents = (string) file_get_contents(base_path($path));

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

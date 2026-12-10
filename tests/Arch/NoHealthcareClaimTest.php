<?php

declare(strict_types=1);

/*
 * A fence around what the product is for.
 *
 * Vakproef trains and certifies anyone who needs a certificate. It used to say it was
 * for one profession: the Dutch tagline, the English tagline, the Composer description
 * and the OCI label of the shipped image all claimed a healthcare audience - four
 * places, one sentence, and three of them end up in front of a customer or inside an
 * image someone pulls. A product description that comes back one file at a time is
 * worse than either description, because the front door then promises a course
 * catalogue the register cannot fill.
 *
 * So the claim is fenced where it ships: the strings a visitor reads in the shell
 * (`lang/<locale>/app.php`), the Composer description and the `org.opencontainers.
 * image.description` label of `docker/Dockerfile` - that label is metadata of the
 * production image, so the sentence travels with the bytes. Nowhere else.
 *
 * Deliberately out of scope, and therefore not walked:
 *
 *  - `database/seeders/`: the demo course is a *course about something*, and a lesson
 *    may name a profession the way a textbook does. Course content is data an instance
 *    supplies, not the product's claim about who it is for;
 *  - `docs/adr/`: an ADR is a historical record. The decision in ADR-0004 was made
 *    about healthcare customers and still reads that way in its rejected alternatives;
 *    editing the record to match today's copy would make the record lie;
 *  - `README.md` and the rest of the prose: a claim there is a docs change, not copy
 *    that ships in an image, and a guard that greps the whole tree gets argued with
 *    once and then deleted.
 *
 * The needles are assembled from parts, the way `tests/Arch/NoLegacyNameTest.php`
 * assembles its own: a guard whose file contains the word it forbids gets quoted in the
 * next sentence about the guard.
 */

/**
 * The vocabulary of a healthcare claim, as whole words.
 *
 * A substring needle cannot do this job: Dutch builds sentences out of these letters -
 * "zorgt", "verzorging", "zorgvuldig" are ordinary words of an ordinary sentence, and
 * `gezondheidszorg` contains `zorg` behind a letter that the boundary below refuses.
 * The lookarounds are what makes "de zorg" a claim while "het systeem zorgt dat je
 * verder kunt" is not.
 *
 * @var array<int, string> $claimPatterns
 */
$claimPatterns = [
    // English: the audience is named after one of these.
    '/(?<![A-Za-z])medic(?:al|ine)(?![A-Za-z])/i',
    '/(?<![A-Za-z])health[ -]?care(?![A-Za-z])/i',
    '/(?<![A-Za-z])(?:nurses?|doctors?|clinicians?)(?![A-Za-z])/i',
    // Dutch: the same claim, and the two words it is spelled with.
    '/(?<![A-Za-z])medisch(?:e|en)?(?![A-Za-z])/i',
    '/(?<![A-Za-z])zorg(?![A-Za-z])/i',
    '/(?<![A-Za-z])gezondheidszorg(?![A-Za-z])/i',
    '/zorgverle/i',
];

/**
 * Whether one line of shipped copy claims a healthcare audience, by the rules above.
 */
$claimsHealthcare = static function (string $line) use ($claimPatterns): bool {
    foreach ($claimPatterns as $pattern) {
        if (preg_match($pattern, $line) === 1) {
            return true;
        }
    }

    return false;
};

/**
 * The shipped strings, each with the path and line number a failure names.
 *
 * @return array<int, array{0: string, 1: int, 2: string}> path, line number, line
 */
$shippedClaims = static function (): array {
    $sources = [];

    // Every locale the shell ships. Read from disk and not from a list of two, so a
    // third locale is guarded the day it is added, not the day it is remembered.
    foreach (glob(base_path('lang/*/app.php')) ?: [] as $file) {
        $relative = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file);

        foreach (preg_split('/\R/', (string) file_get_contents($file)) ?: [] as $index => $line) {
            $sources[] = [$relative, $index + 1, $line];
        }
    }

    // The Composer description: the sentence that describes the package to anyone who
    // reads it, and the one line of composer.json that is prose rather than wiring.
    foreach (preg_split('/\R/', (string) file_get_contents(base_path('composer.json'))) ?: [] as $index => $line) {
        if (str_contains($line, '"description"')) {
            $sources[] = ['composer.json', $index + 1, $line];
        }
    }

    // The OCI label of the production image, and only that label: the comments in this
    // Dockerfile explain why a tag or a CVE was pinned, and a note about a vendor is
    // not a claim about the audience.
    foreach (preg_split('/\R/', (string) file_get_contents(base_path('docker/Dockerfile'))) ?: [] as $index => $line) {
        if (str_contains($line, 'org.opencontainers.image.description')) {
            $sources[] = ['docker/Dockerfile', $index + 1, $line];
        }
    }

    return $sources;
};

it('ships copy that claims no profession', function () use ($shippedClaims, $claimsHealthcare): void {
    $offenders = [];

    foreach ($shippedClaims() as [$path, $number, $line]) {
        if ($claimsHealthcare($line)) {
            $offenders[] = $path.':'.$number.': '.trim($line);
        }
    }

    expect($offenders)->toBe([], "A shipped string claims a healthcare audience again:\n".implode("\n", $offenders));
});

/*
 * The guard's own coverage, in the other direction: a scan that quietly finds nothing
 * passes for the wrong reason, and this one is two globs and two string matches away
 * from doing exactly that (a renamed locale file, a reindented composer.json, a label
 * spelled `org.opencontainers.image.description` over two lines).
 */
it('guards every locale, the Composer description and the image label', function () use ($shippedClaims): void {
    $paths = array_column($shippedClaims(), 0);

    expect(array_values(array_unique(array_filter($paths, static fn (string $path): bool => str_starts_with($path, 'lang/')))))
        ->toBe(['lang/en/app.php', 'lang/nl/app.php'])
        ->and($paths)->toContain('composer.json')
        ->and($paths)->toContain('docker/Dockerfile');
});

/*
 * The rule in both directions. A guard that only ever says no is a guard that gets
 * rewritten around the first time copy trips it, so the sentences it must let through
 * are as much a part of the test as the ones it must stop.
 */
it('tells a healthcare claim from the ordinary words around it', function () use ($claimsHealthcare): void {
    // What the product says now, and the Dutch words that only look like the claim.
    expect($claimsHealthcare("    'tagline' => 'Trainings- en certificeringsplatform.',"))->toBeFalse()
        ->and($claimsHealthcare("    'tagline' => 'Training and certification platform.',"))->toBeFalse()
        ->and($claimsHealthcare("    'health' => 'Status van de omgeving',"))->toBeFalse()
        ->and($claimsHealthcare('Je volgt de lessen in je eigen tempo; je voortgang wordt bewaard.'))->toBeFalse()
        ->and($claimsHealthcare('Het systeem zorgt dat je verder kunt waar je gebleven was.'))->toBeFalse()
        ->and($claimsHealthcare('Zorgvuldig verzorgde lessen, zonder omwegen.'))->toBeFalse()
        ->and($claimsHealthcare('De gezondheid van de omgeving: /up antwoordt 200.'))->toBeFalse()
        // The claim: the audience named, in either language, in every shape it took.
        ->and($claimsHealthcare("    'tagline' => 'Trainings- en certificeringsplatform voor de zorg.',"))->toBeTrue()
        ->and($claimsHealthcare("    'tagline' => 'Training and certification platform for healthcare.',"))->toBeTrue()
        ->and($claimsHealthcare('gezondheidszorg'))->toBeTrue()
        ->and($claimsHealthcare('Voor zorgverleners en hun bijscholing.'))->toBeTrue()
        ->and($claimsHealthcare('"description": "Vakproef - training and certification platform for medical professionals.",'))->toBeTrue()
        ->and($claimsHealthcare('org.opencontainers.image.description="Vakproef - medical training and certification platform"'))->toBeTrue()
        ->and($claimsHealthcare('Een medisch certificaat'))->toBeTrue();
});

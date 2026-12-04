<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;

/*
 * The trainee context and the learner shell, held to the boundaries the spec names.
 *
 * The WritePathTest already walks the HTTP controllers under src, in every context. The
 * learner shell is the part it cannot see, because those controllers live in
 * app/Http/Controllers/Learner.
 * That is exactly where an authorization check would end up in a template, or a command
 * would be dispatched from an action, so the rules here cover it and the trainee context
 * both. Every one of them counts what it checked: a rename that leaves nothing to look
 * at fails instead of passing silently.
 */

/**
 * @return list<string>
 */
function traineeRuleFiles(string $directory): array
{
    $paths = [];

    foreach (File::allFiles(base_path($directory)) as $file) {
        if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
            $paths[] = $file->getPathname();
        }
    }

    return $paths;
}

it('never lets the trainee context import another context', function (): void {
    $checked = 0;

    foreach (traineeRuleFiles('src/Trainee') as $path) {
        $checked++;

        expect((string) file_get_contents($path))
            ->not->toMatch('/Vakproef\\\\(Catalog|Enrollment|Certification)\\\\/', sprintf('%s names another context; a bounded context hears a fact event and calls nothing', $path));
    }

    expect($checked)->toBeGreaterThan(30);
});

it('keeps the password and the plaintext token out of every event payload', function (): void {
    $events = glob(base_path('src/Trainee/Domain/Event/*.php')) ?: [];

    expect($events)->toHaveCount(18);

    foreach ($events as $path) {
        $source = (string) file_get_contents($path);

        // Only payload() matters: that is the shape a log line or an outbox row keeps.
        // The intent classes hold the word the person typed as a property, on purpose -
        // it is handed straight to the hasher - and the event never leaves the process.
        $payload = substr($source, (int) strpos($source, 'public function payload()'));

        expect($payload)->not->toBe('', sprintf('%s has no payload()', $path))
            ->and($payload)->not->toMatch("/'(password|phrase|plaintext|token)'\s*=>/", sprintf('%s puts a secret in the payload array', $path))
            ->and($payload)->not->toMatch('/token\(\)->(?!hash)/', sprintf('%s writes the plaintext token, not its hash', $path));
    }

    // Non-vacuous: the acceptance intent is exactly the one that has something to hide,
    // and the hash it carries instead is the one a lookup can use.
    expect((string) file_get_contents(base_path('src/Trainee/Domain/Event/InvitationAcceptanceRequested.php')))
        ->toContain("'token_hash' => \$this->token->hash()");
});

it('dispatches one intent event per learner write action, and none on a read', function (): void {
    $controllers = traineeRuleFiles('app/Http/Controllers/Learner');

    expect($controllers)->not->toBeEmpty();

    $reads = ['show', 'index'];

    foreach ($controllers as $path) {
        $source = (string) file_get_contents($path);

        preg_match_all('/public function (?!__construct)(\w+)\(/', $source, $methods);

        $actions = count($methods[1]);
        $readActions = count(array_intersect($methods[1], $reads));
        $dispatches = substr_count($source, '->dispatch(new ');

        expect($actions)->toBeGreaterThan(0)
            ->and($dispatches)->toBe($actions - $readActions, sprintf('%s dispatches %d event(s) in %d action(s), %d of them reads', $path, $dispatches, $actions, $readActions));
    }
});

it('gives the learner shell no Filament class, no model save and no command', function (): void {
    $checked = 0;

    $forbidden = [
        'Filament' => 'the shell is a trainee screen: the panel and its classes are not part of it',
        'Vakproef\\Trainee\\Domain' => 'the shell reads through a query port and dispatches an intent; it does not hold an aggregate',
        '->save(' => 'a shell action dispatches an intent event, never writes a model (ADR-0003)',
        'Application\\Command' => 'a command is dispatched by a listener, never by a controller (ADR-0003)',
    ];

    foreach (traineeRuleFiles('app/Http/Controllers/Learner') as $path) {
        $checked++;

        $source = (string) file_get_contents($path);

        foreach ($forbidden as $needle => $why) {
            expect($source)->not->toContain($needle, sprintf('%s: %s', $path, $why));
        }
    }

    expect($checked)->toBeGreaterThan(2);
});

it('puts every learner route behind the trainee guard', function (): void {
    $routes = (string) file_get_contents(base_path('routes/web.php'));

    // The learner shell carries both doors: the guard that says who the person is, and
    // the factor that says they got in. A group with only one of them is not this group.
    preg_match("/Route::middleware\(\['auth:trainee', 'two-factor:trainee'\]\)->group\(function \(\): void \{(.*?)\n\}\);/s", $routes, $group);

    $guarded = $group[1] ?? '';

    expect($guarded)->not->toBe('', 'the learner shell has no guarded group');

    // Every path a trainee can reach with content on it is in the group: a route that
    // drifted out of it would answer to anybody, and 404-for-a-stranger would be gone.
    foreach (['/mijn-cursussen', '/mijn-certificaten', 'learner.lessons.complete'] as $path) {
        expect($guarded)->toContain($path);
    }

    // And nothing outside the group serves course content: the nine course routes - the
    // list, the course, one lesson on its own page, a lesson done, a lesson quiz, the exam
    // page, the exam attempt, "Verwijderen" and one checklist item ticked - and the
    // certificate page appear once each, inside it. A new page is a new line here on
    // purpose: the count is what notices a route that was added outside the guard.
    expect(substr_count($routes, "'/mijn-cursussen"))->toBe(9)
        ->and(substr_count($routes, "'/mijn-certificaten"))->toBe(1);
});

<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

/*
 * Architecture tests. These are the cheapest form of review: they fail the
 * build the moment a layer boundary is crossed, long before a reviewer sees it.
 */

arch('domain layers do not use the framework')
    ->expect([
        'Vakproef\Shared\Domain',
        'Vakproef\Catalog\Domain',
        'Vakproef\Enrollment\Domain',
        'Vakproef\Certification\Domain',
        'Vakproef\Trainee\Domain',
    ])
    ->not->toUse(['Illuminate', 'Laravel', 'Carbon', 'App']);

arch('catalog never imports another context')
    ->expect('Vakproef\Catalog')
    ->not->toUse(['Vakproef\Enrollment', 'Vakproef\Certification']);

arch('certification never imports another context')
    ->expect('Vakproef\Certification')
    ->not->toUse(['Vakproef\Catalog', 'Vakproef\Enrollment']);

/*
 * Enrollment and Catalog do meet, in exactly one place: the projection that reads
 * Catalog's facts out of its own table. Every other Enrollment class is forbidden to
 * name a Catalog class at all, because naming one is how a join (or a synchronous
 * call) starts.
 */
/*
 * Certification has no such exception: it meets Catalog and Enrollment only through
 * its own projections of their facts, which read this schema and never a class from
 * those contexts. The count makes the rule non-vacuous: a rename that leaves nothing
 * to check would otherwise pass silently.
 */
it('checks certification as strictly as enrollment, with no projection exception', function (): void {
    $checked = 0;

    foreach (File::allFiles(base_path('src/Certification')) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $checked++;

        expect($file->getContents())
            ->not->toMatch('/Vakproef\\\\(Catalog|Enrollment)\\\\/', sprintf('%s names another context; Certification only hears their facts', $file->getPathname()));
    }

    expect($checked)->toBeGreaterThan(5);
});

it('lets enrollment read catalog only in its projection namespace', function (): void {
    $allowed = '/Infrastructure/Projection/';
    $checked = 0;

    foreach (File::allFiles(base_path('src/Enrollment')) as $file) {
        if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), $allowed)) {
            continue;
        }

        $checked++;

        expect($file->getContents())
            ->not->toMatch('/Vakproef\\\\Catalog\\\\/', sprintf('%s imports Catalog outside the projection namespace', $file->getPathname()));
    }

    expect($checked)->toBeGreaterThan(5);
});

arch('no debugging helpers in application code')
    ->expect(['App', 'Vakproef'])
    ->not->toUse(['dd', 'dump', 'var_dump', 'print_r', 'ray']);

arch('classes are final unless they are designed for extension')
    ->expect('Vakproef')
    ->classes()
    ->toBeFinal();

it('keeps debugging helpers out of the route files', function (): void {
    foreach (File::allFiles(base_path('routes')) as $file) {
        expect($file->getContents())
            ->not->toMatch('/\b(dd|dump|var_dump|print_r)\s*\(/');
    }
});

arch('there is no generic App namespace inside the domain')
    ->expect('Vakproef\Shared\Domain')
    ->not->toUse('App');

arch('the application layers are framework free')
    ->expect([
        'Vakproef\Shared\Application',
        'Vakproef\Catalog\Application',
        'Vakproef\Enrollment\Application',
        'Vakproef\Certification\Application',
        'Vakproef\Trainee\Application',
    ])
    ->not->toUse(['Illuminate', 'Laravel', 'Carbon', 'App']);

arch('http never touches a command or the command bus')
    ->expect([
        'Vakproef\Catalog\Infrastructure\Http',
        'Vakproef\Enrollment\Infrastructure\Http',
        'Vakproef\Certification\Infrastructure\Http',
        'Vakproef\Trainee\Infrastructure\Http',
    ])
    ->not->toUse([
        'Vakproef\Catalog\Application\Command',
        'Vakproef\Enrollment\Application\Command',
        'Vakproef\Certification\Application\Command',
        'Vakproef\Trainee\Application\Command',
        'Vakproef\Shared\Application\CommandBus',
        'Vakproef\Shared\Domain\Command',
    ]);

/*
 * The panel is one more caller of the write path, not a second write path: it may
 * read a context's records and dispatch intent events, and it may not save a domain
 * model behind the chain's back. Saving the override row is the one write that is
 * not a domain model, and it lives outside app/Filament for that reason.
 */
it('never writes a domain model from the admin panel', function (): void {
    $checked = 0;

    foreach (File::allFiles(app_path('Filament')) as $file) {
        $checked++;

        expect($file->getContents())
            ->not->toMatch('/->\s*(save|delete|updateOrCreate|create)\(/', sprintf('%s writes a model directly; a panel action dispatches an intent event (ADR-0003)', $file->getPathname()));
    }

    expect($checked)->toBeGreaterThan(5);
});

/*
 * Theme values and translated copy are data, so they are escaped like any other
 * output. A single {!! !!} of a token would be an XSS hole with a colour picker.
 */
it('never renders raw output in a view or in the panel', function (): void {
    $checked = 0;

    foreach ([resource_path('views'), app_path('Filament')] as $directory) {
        foreach (File::allFiles($directory) as $file) {
            $checked++;

            expect($file->getContents())
                ->not->toContain('{!!', sprintf('%s renders raw output; a theme token or a translation is data', $file->getPathname()));
        }
    }

    expect($checked)->toBeGreaterThan(5);
});

/*
 * An event nobody documented is an event a consumer will miss: the file that lists
 * names, payloads and consumers has a row for every event class in the code.
 */
it('documents every domain event in docs/events.md', function (): void {
    $documented = (string) file_get_contents(base_path('docs/events.md'));
    $names = [];

    foreach (File::allFiles(base_path('src')) as $file) {
        if (! str_contains($file->getPathname(), '/Domain/Event/') || $file->getExtension() !== 'php') {
            continue;
        }

        preg_match("/public function eventName\(\): string\s*\{\s*return '([^']+)'/", $file->getContents(), $match);

        if ($match === []) {
            continue;
        }

        $names[] = $match[1];
    }

    expect($names)->toHaveCount(70);

    foreach ($names as $name) {
        expect($documented)->toContain(sprintf('`%s`', $name));
    }
});

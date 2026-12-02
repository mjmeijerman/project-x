<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

/*
 * Architecture tests. These are the cheapest form of review: they fail the
 * build the moment a layer boundary is crossed, long before a reviewer sees it.
 */

arch('domain layers do not use the framework')
    ->expect([
        'Credentia\Shared\Domain',
        'Credentia\Catalog\Domain',
        'Credentia\Enrollment\Domain',
        'Credentia\Certification\Domain',
    ])
    ->not->toUse(['Illuminate', 'Laravel', 'Carbon', 'App']);

arch('catalog never imports another context')
    ->expect('Credentia\Catalog')
    ->not->toUse(['Credentia\Enrollment', 'Credentia\Certification']);

arch('certification never imports another context')
    ->expect('Credentia\Certification')
    ->not->toUse(['Credentia\Catalog', 'Credentia\Enrollment']);

/*
 * Enrollment and Catalog do meet, in exactly one place: the projection that reads
 * Catalog's facts out of its own table. Every other Enrollment class is forbidden to
 * name a Catalog class at all, because naming one is how a join (or a synchronous
 * call) starts.
 */
it('lets enrollment read catalog only in its projection namespace', function (): void {
    $allowed = '/Infrastructure/Projection/';
    $checked = 0;

    foreach (File::allFiles(base_path('src/Enrollment')) as $file) {
        if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), $allowed)) {
            continue;
        }

        $checked++;

        expect($file->getContents())
            ->not->toMatch('/Credentia\\\\Catalog\\\\/', sprintf('%s imports Catalog outside the projection namespace', $file->getPathname()));
    }

    expect($checked)->toBeGreaterThan(5);
});

arch('no debugging helpers in application code')
    ->expect(['App', 'Credentia'])
    ->not->toUse(['dd', 'dump', 'var_dump', 'print_r', 'ray']);

arch('classes are final unless they are designed for extension')
    ->expect('Credentia')
    ->classes()
    ->toBeFinal();

it('keeps debugging helpers out of the route files', function (): void {
    foreach (File::allFiles(base_path('routes')) as $file) {
        expect($file->getContents())
            ->not->toMatch('/\b(dd|dump|var_dump|print_r)\s*\(/');
    }
});

arch('there is no generic App namespace inside the domain')
    ->expect('Credentia\Shared\Domain')
    ->not->toUse('App');

arch('the application layers are framework free')
    ->expect([
        'Credentia\Shared\Application',
        'Credentia\Catalog\Application',
        'Credentia\Enrollment\Application',
    ])
    ->not->toUse(['Illuminate', 'Laravel', 'Carbon', 'App']);

arch('http never touches a command or the command bus')
    ->expect([
        'Credentia\Catalog\Infrastructure\Http',
        'Credentia\Enrollment\Infrastructure\Http',
    ])
    ->not->toUse([
        'Credentia\Catalog\Application\Command',
        'Credentia\Enrollment\Application\Command',
        'Credentia\Shared\Application\CommandBus',
        'Credentia\Shared\Domain\Command',
    ]);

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

    expect($names)->toHaveCount(13);

    foreach ($names as $name) {
        expect($documented)->toContain(sprintf('`%s`', $name));
    }
});

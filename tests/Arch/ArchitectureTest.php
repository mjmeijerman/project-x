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

arch('bounded contexts do not import each other')
    ->expect('Credentia\Catalog')
    ->not->toUse(['Credentia\Enrollment', 'Credentia\Certification'])
    ->and('Credentia\Enrollment')
    ->not->toUse(['Credentia\Catalog', 'Credentia\Certification'])
    ->and('Credentia\Certification')
    ->not->toUse(['Credentia\Catalog', 'Credentia\Enrollment']);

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
        'Credentia\Enrollment\Application',
    ])
    ->not->toUse(['Illuminate', 'Laravel', 'Carbon', 'App']);

arch('http never touches a command or the command bus')
    ->expect('Credentia\Enrollment\Infrastructure\Http')
    ->not->toUse([
        'Credentia\Enrollment\Application\Command',
        'Credentia\Shared\Application\CommandBus',
        'Credentia\Shared\Domain\Command',
    ]);

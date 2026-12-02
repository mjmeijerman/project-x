<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;

/*
 * The panel asks the domain; it does not keep its own copy of a rule. A status
 * comparison or a count in app/Filament is how the two answers drift apart again, and
 * a hidden action that disagrees with the aggregate is worse than no hiding at all.
 */

it('keeps course rules out of the panel', function (): void {
    $checked = 0;

    foreach (File::allFiles(base_path('app/Filament')) as $file) {
        if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php') {
            continue;
        }

        $checked++;

        // The three course statuses and a lesson count are the shape a copy of the
        // rule takes. An outbox message has a status of its own; that is not a rule.
        expect($file->getContents())
            ->not->toMatch('/count\(\$lessons\)|\'draft\'|\'published\'|\'archived\'/', sprintf('%s carries its own copy of a course rule', $file->getPathname()));
    }

    expect($checked)->toBeGreaterThan(5);
});

it('asks the aggregate what each course action may do', function (): void {
    $resource = (string) file_get_contents(base_path('app/Filament/Resources/CourseResource.php'));

    expect($resource)
        ->toContain('app(CourseRules::class)->canBePublished(')
        ->toContain('app(CourseRules::class)->canBeEdited(')
        ->toContain('app(CourseRules::class)->canBeArchived(');
});

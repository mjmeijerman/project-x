<?php

declare(strict_types=1);

use Tests\Support\ContentLint;

const DEMO_CONTENT_ROOT = __DIR__.'/../../../database/seeders/content';

it('keeps every lesson free of the mistakes a translation leaves behind', function (): void {
    $problems = ContentLint::problemsInTree(DEMO_CONTENT_ROOT);

    expect($problems)->toBe([]);
});

it('catches a doubled article, a stray Dutch word and a whisper from the interview', function (string $path, string $text, string $expected): void {
    $problems = ContentLint::problemsIn($path, $text);

    expect(implode(' ', $problems))->toContain($expected);
})->with([
    'doubled article' => ['nl/00-setup.md', 'In het het project staat een fout.', 'doubled article'],
    'dutch word in english' => ['en/00-setup.md', 'The lesson is niet finished yet.', 'Dutch word'],
    'first person' => ['nl/00-setup.md', 'Ik heb de migratie gisteren gedraaid.', 'first person'],
    'the interview' => ['nl/00-setup.md', 'Dit is de vacaturestack die je gaat gebruiken.', 'forbidden word'],
    'an undefined project' => ['nl/00-setup.md', 'In het eindproject-project bouw je dit.', 'eindproject'],
    'the repository on disk' => ['nl/00-setup.md', 'Zie /home/mark/projects/project-x voor de code.', 'repository path'],
    // Translated sentence by sentence, headings left in Dutch: the seeder then finds no
    // body, and the course stops being publishable without anyone touching a sentence.
    'an English lesson with Dutch headings' => ['en/00-setup.md', "---\ntitle: Setup\n---\n\n## Wat je hier leert\n\nA paragraph.\n\n## Uitleg\n\nAnother paragraph.\n", 'lesson section heading'],
]);

it('says nothing about a lesson that is written well', function (): void {
    $clean = "---\ntitle: Routing\norder: 1\nslug: routing\nminutes: 30\n---\n\n# Routing\n\n## Wat je hier leert\n\nEen route lezen.\n\n## Uitleg\n\nEen route koppelt een URL aan een class. Je ziet het resultaat meteen.\n\n## Klaar als\n\nJe een eigen route hebt toegevoegd.\n";

    expect(ContentLint::problemsIn('nl/01-routing.md', $clean))->toBe([]);
});

it('has a lesson and a question set for every module in the manifest, in both locales', function (): void {
    $manifest = json_decode((string) file_get_contents(DEMO_CONTENT_ROOT.'/manifest.json'), true);

    expect($manifest)->toBeArray()->not->toBeEmpty();

    foreach ($manifest as $module) {
        foreach (['nl', 'en'] as $locale) {
            expect(DEMO_CONTENT_ROOT.'/'.$locale.'/'.sprintf('%02d-%s.md', $module['order'], $module['slug']))
                ->toBeReadableFile()
                ->and(DEMO_CONTENT_ROOT.'/questions/'.$locale.'/'.sprintf('%02d-%s.json', $module['order'], $module['slug']))
                ->toBeReadableFile();
        }
    }
});

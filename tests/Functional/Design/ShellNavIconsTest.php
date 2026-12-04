<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Vakproef\Shared\Infrastructure\Http\VisitorPreferences;

/*
 * The learner's top bar speaks in glyphs too (spec, "Icons instead of text labels").
 *
 * It used to be three words - Cursussen, Certificaten, Uitloggen - next to the two icon
 * switches, so the bar mixed a word row with a picture row and the words changed width
 * when the language did. Three universal meanings are now three boxes, each with the name
 * it draws for: `title` for a pointer, `aria-label` for a screen reader, the same string
 * for both, and the current page still marked with `aria-current`.
 *
 * What stays a word: the certificate card's "Openen", because it is the one action of that
 * card, and the confirmation dialogs behind the row actions, because a person decides there.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptyCertificationSchema();
    emptySharedSchema();
    emptyCatalogSchema();
});

function navXPath(string $html): DOMXPath
{
    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML($html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    return new DOMXPath($document);
}

it('draws the way around the learner shell as three named glyphs', function (): void {
    $trainee = aTrainee();

    $html = $this->actingAs($trainee, 'trainee')
        ->withCookie(VisitorPreferences::THEME_COOKIE, 'dark')
        ->get(route('learner.courses.index'))
        ->assertOk()
        ->getContent() ?: '';

    $xpath = navXPath($html);
    $nav = $xpath->query('//header//nav');

    expect($nav)->not->toBeFalse();

    /** @var list<DOMElement> $controls */
    $controls = [];

    foreach ($xpath->query('//header//nav//a | //header//nav//button') ?: [] as $control) {
        if ($control instanceof DOMElement) {
            $controls[] = $control;
        }
    }

    expect($controls)->toHaveCount(3);

    /** @var list<string> $names */
    $names = [];

    foreach ($controls as $control) {
        $name = trim($control->getAttribute('aria-label'));

        // A box with a drawing and no name is a button nobody can hear; a box with a word
        // in it is the word row this replaced.
        expect($name)->not->toBe('')
            ->and($control->getAttribute('title'))->toBe($name)
            ->and($control->getElementsByTagName('use')->length)->toBe(1)
            ->and(trim($control->textContent))->toBe('');

        $names[] = $name;
    }

    expect($names)->toBe([
        __('trainee.shell.courses'),
        __('trainee.shell.certificates'),
        __('trainee.login.logout'),
    ]);

    // Which page you are on is still spoken, not only drawn.
    $current = $xpath->query('//header//nav//*[@aria-current="page"]');

    expect($current === false ? 0 : $current->length)->toBe(1);
});

it('keeps the certificate card’s one action in words', function (): void {
    $trainee = aTrainee();

    DB::connection('certification')->table('certificates')->insert([
        'id' => uuid(4)->toString(),
        'number' => 'CERT-2026-7F6K-9QX2',
        'learner_id' => (string) $trainee->getKey(),
        'learner_name' => 'Anna de Vries',
        'course_id' => uuid(2)->toString(),
        'course_title' => 'EHBO voor de praktijk',
        'issued_at' => '2026-01-02 09:00:00',
        'revoked_at' => null,
        'revoke_reason' => null,
    ]);

    $html = $this->actingAs($trainee, 'trainee')
        ->get(route('learner.certificates.index'))
        ->assertOk()
        ->getContent() ?: '';

    // The primary action of a card is a word: the card is about the certificate, and a
    // glyph would make the reader guess which certificate it opens.
    expect($html)->toContain(__('trainee.certificates.check'));

    // The mark that says "a new tab" is a drawing now, not the character ↗.
    expect($html)->not->toContain('↗');
});

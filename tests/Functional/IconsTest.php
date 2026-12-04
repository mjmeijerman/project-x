<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Shared\Domain\Id;
use Vakproef\Shared\Infrastructure\Http\VisitorPreferences;

/*
 * Icons instead of text labels (docs/../specs/pr20-design-audit.md, "Icons instead of
 * text labels").
 *
 * The rule has two halves and this file pins both. The first half is what a glyph may
 * replace: universal meanings only - a language, a palette, a lock, an eye, a fold - and
 * never a word that carries a sentence, a screen's primary action or a destructive
 * confirmation. The second half is what a glyph must carry: a name, because an `aria-hidden`
 * drawing says nothing to a screen reader, and a title, because a person with a pointer
 * cannot hover an idea.
 *
 * What is asserted here is the mechanical part, because that is the part that rots:
 *
 *   - one sprite per page, and every `use` in the page points at a symbol that page defines
 *     (a typo in a glyph name is an invisible button, not a warning);
 *   - every `<svg>` outside the sprite goes through the component (`data-icon`), so there is
 *     no second hand-drawn eye hiding in a view;
 *   - every control that holds an icon has an accessible name and a title, and the two are
 *     the same string;
 *   - the character glyphs the shell used to draw (🔒, ✓) are gone from the markup;
 *   - both languages carry the keys the switch names itself with, and the two lang files
 *     hold the same keys, so a missing translation is a red test and not an empty button.
 *
 * The measured half - that the row does not move when a person switches language or mode -
 * is a browser question and lives in tests/e2e/icons.spec.ts, with the bounding box.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptyCertificationSchema();
    emptySharedSchema();
    emptyCatalogSchema();

    seedCourseCurriculum(uuid(2), [uuid(10), uuid(11), uuid(12)], [], 'published', 1, 'EHBO voor de praktijk');
    iconsContent();

    $this->trainee = aTrainee();
    iconsEnrolment(Id::fromString((string) $this->trainee->getKey()));
});

/** The three pages that carry a shell: the landing, a door, and the learner's course. */
function iconsCourse(): string
{
    return '/mijn-cursussen/'.uuid(2)->toString();
}

function iconsLesson(int $position): string
{
    return iconsCourse().'/les/'.$position;
}

/** One enrolled trainee in the three-lesson course, so the lesson index is drawn. */
function iconsEnrolment(Id $learnerId): Enrollment
{
    $enrollment = Enrollment::enroll(
        uuid(3),
        $learnerId,
        learnerName('Anna de Vries'),
        uuid(2),
        [uuid(10), uuid(11), uuid(12)],
        [],
        at('2026-01-01 09:00:00'),
    );

    app(EnrollmentRepository::class)->save($enrollment);
    $enrollment->pullEvents();

    return $enrollment;
}

/** The text of the three lessons, translated, which the lesson index reads its titles from. */
function iconsContent(): void
{
    $now = '2026-01-01 09:00:00';

    DB::connection('enrollment')->table('enrollment_course_content')->updateOrInsert(
        ['course_id' => uuid(2)->toString()],
        [
            'title' => json_encode(['nl' => 'EHBO voor de praktijk', 'en' => 'First aid in practice']),
            'summary' => json_encode(['nl' => 'Een korte cursus.', 'en' => 'A short course.']),
            'version' => 1,
            'source_event_id' => uuid(950)->toString(),
            'updated_at' => $now,
        ],
    );

    foreach ([10 => 1, 11 => 2, 12 => 3] as $lesson => $position) {
        DB::connection('enrollment')->table('enrollment_lesson_content')->updateOrInsert(
            ['course_id' => uuid(2)->toString(), 'lesson_id' => uuid($lesson)->toString()],
            [
                'minutes' => 20,
                'title' => json_encode(['nl' => 'Les '.$position, 'en' => 'Lesson '.$position]),
                'body' => json_encode(['nl' => 'Inhoud van les '.$position.'.', 'en' => 'Content of lesson '.$position.'.']),
                'objectives' => json_encode(['nl' => '- Doel '.$position, 'en' => '- Goal '.$position]),
                'done_when' => json_encode(['nl' => "- [ ] Klaar $position", 'en' => '- [ ] Done']),
                'source_event_id' => uuid(960 + $position)->toString(),
                'updated_at' => $now,
            ],
        );
    }
}

/**
 * A page as a queryable tree: `loadHTML` never throws, it warns, and the warnings are the
 * browser's tolerance for markup we did not write.
 */
function iconsXPath(string $html): DOMXPath
{
    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML($html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    return new DOMXPath($document);
}

/**
 * The text a screen reader gets from a control: the name it was given, or the words it
 * shows. A drawing inside the control contributes nothing, which is the whole point of
 * `aria-hidden`.
 */
function iconsSpokenName(DOMElement $control): string
{
    $label = trim($control->getAttribute('aria-label'));

    if ($label !== '') {
        return $label;
    }

    $text = '';

    foreach ($control->childNodes as $child) {
        if ($child instanceof DOMText) {
            $text .= $child->nodeValue;
        }
    }

    return trim((string) preg_replace('/\s+/', ' ', $text));
}

it('draws the whole shell from one sprite, emitted once per page', function (): void {
    $html = $this->actingAs($this->trainee, 'trainee')->get(iconsCourse())->assertOk()->getContent() ?: '';

    // The page uses a dozen glyphs and carries the sprite exactly once: a second copy is
    // a second `<svg>` per icon, which is what the rule forbids.
    expect(substr_count($html, 'data-icon-sprite'))->toBe(1)
        ->and(substr_count($html, '<symbol'))->toBeGreaterThanOrEqual(10);
});

it('keeps every drawing on the page inside the sprite component', function (): void {
    $pages = [
        'landing' => $this->get('/')->assertOk()->getContent() ?: '',
        'login' => $this->get('/login')->assertOk()->getContent() ?: '',
        'course' => $this->actingAs($this->trainee, 'trainee')->get(iconsCourse())->assertOk()->getContent() ?: '',
    ];

    foreach ($pages as $where => $html) {
        $xpath = iconsXPath($html);

        // Two kinds of `<svg>` may exist: the sprite itself, and an icon the component
        // drew from it. Anything else is a page inventing its own drawing.
        foreach ($xpath->query('//svg') ?: [] as $svg) {
            if (! $svg instanceof DOMElement) {
                continue;
            }

            expect($svg->hasAttribute('data-icon-sprite') || $svg->hasAttribute('data-icon'))->toBeTrue(
                $where.': an svg that is neither the sprite nor one of its icons',
            );
            expect($svg->getAttribute('aria-hidden'))->toBe('true', $where.': an icon that talks');
        }

        // ... and every `use` names a symbol that this page defines.
        $symbols = [];

        foreach ($xpath->query('//symbol') ?: [] as $symbol) {
            if ($symbol instanceof DOMElement) {
                $symbols[] = $symbol->getAttribute('id');
            }
        }

        expect($symbols)->not->toBeEmpty($where.': no sprite on the page');

        foreach ($xpath->query('//use') ?: [] as $use) {
            if (! $use instanceof DOMElement) {
                continue;
            }

            $target = substr($use->getAttribute('href'), 1);

            expect(in_array($target, $symbols, true))->toBeTrue($where.': an icon that points at nothing');
        }
    }
});

it('names every control that holds an icon, with the title a pointer reads', function (): void {
    $pages = [
        'landing' => $this->get('/')->assertOk()->getContent() ?: '',
        'login' => $this->get('/login')->assertOk()->getContent() ?: '',
        'course' => $this->actingAs($this->trainee, 'trainee')->get(iconsCourse())->assertOk()->getContent() ?: '',
    ];

    foreach ($pages as $where => $html) {
        $xpath = iconsXPath($html);

        /** @var list<string> $named */
        $named = [];

        foreach ($xpath->query('//button | //a') ?: [] as $control) {
            if (! $control instanceof DOMElement) {
                continue;
            }

            $icons = $control->getElementsByTagName('use');

            if ($icons->length === 0) {
                continue;
            }

            $name = iconsSpokenName($control);

            expect($name)->not->toBe('', $where.': a control whose only content is a drawing');
            expect($control->getAttribute('title'))->toBe($name, $where.': the tooltip and the name disagree');

            $named[] = $name;
        }

        expect($named)->not->toBeEmpty($where.': no control on this page shows an icon');
    }
});

it('names each switch as a group, and gives it exactly one pressed option', function (): void {
    // A visitor who has chosen dark: the language is always decided (the request has one),
    // and the palette is decided only once somebody has picked - the default is "follow the
    // system", which is a state and not a choice.
    $html = $this->withCookie(VisitorPreferences::THEME_COOKIE, 'dark')
        ->get('/')
        ->assertOk()
        ->getContent() ?: '';

    $xpath = iconsXPath($html);

    $groups = $xpath->query('//*[contains(@class, "prefs")]//*[@role="group"]');

    expect($groups)->not->toBeFalse()
        ->and($groups === false ? 0 : $groups->length)->toBe(2);

    /** @var list<string> $pressed */
    $pressed = [];

    foreach ($groups === false ? [] : $groups as $group) {
        if (! $group instanceof DOMElement) {
            continue;
        }

        // The glyph labels the group, so a person hears which switch a button belongs to
        // before hearing the button - and the buttons themselves stay short.
        expect($group->getAttribute('aria-label'))->not->toBe('');

        $on = [];

        foreach ($xpath->query('.//button', $group) ?: [] as $button) {
            if (! $button instanceof DOMElement) {
                continue;
            }

            // Every switch control is a box with its state inside it, and the state is
            // spoken: one of two answers, and a tooltip for the pointer.
            expect($button->getAttribute('aria-pressed'))->toBeIn(['true', 'false'])
                ->and($button->getAttribute('title'))->not->toBe('');

            // A control that shows a word is named by that word and explained in the
            // title; a control that shows only a glyph must be named, and named with the
            // same words a pointer reads.
            if (iconsSpokenName($button) === '') {
                expect($button->getAttribute('aria-label'))->not->toBe('')
                    ->and($button->getAttribute('title'))->toBe($button->getAttribute('aria-label'));
            }

            if ($button->getAttribute('aria-pressed') === 'true') {
                $on[] = iconsSpokenName($button);
            }
        }

        expect($on)->toHaveCount(1, 'a switch with no option on, or with two');

        $pressed = [...$pressed, ...$on];
    }

    // The language answers to its own code, in its own language tag; the palette, which is
    // glyphs only, answers with the switch's name and the chosen mode.
    expect($pressed)->toBe(['NL', __('app.appearance').': '.__('app.dark')]);
});

it('has no character glyph left where the shell used to draw one', function (): void {
    $html = $this->actingAs($this->trainee, 'trainee')->get(iconsCourse())->assertOk()->getContent() ?: '';

    // The lock and the tick were emoji: a font decided their size, their colour and
    // whether the platform had them at all.
    expect($html)->not->toContain('🔒')
        ->not->toContain('✓')
        ->toContain('href="#vp-icon-lock"');

    // Nothing else in the markup is a pictograph either. The stylesheet is read separately:
    // the tick a checkbox list draws with `content` is a typographic bullet, not a control
    // with a name, and it is deliberately out of scope here.
    $markup = (string) preg_replace('#<style\b[^>]*>.*?</style>#is', '', $html);

    preg_match('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $markup, $found);

    expect($found)->toBe([], 'a character glyph was drawn instead of an icon');
});

it('carries every key the switches name themselves with, in both languages', function (): void {
    /** @var array<string, mixed> $dutch */
    $dutch = require lang_path('nl/app.php');
    /** @var array<string, mixed> $english */
    $english = require lang_path('en/app.php');

    // The two files decide which keys exist (ADR-0005): a key in one and not the other is a
    // button that says nothing in one language, and the admin may only override a value.
    expect(iconsKeys($english))->toBe(iconsKeys($dutch));

    foreach (['nl', 'en'] as $locale) {
        app()->setLocale($locale);

        expect(__('app.language_code.nl'))->not->toBe('app.language_code.nl')
            ->and(__('app.language_code.en'))->not->toBe('app.language_code.en')
            ->and(__('app.language'))->not->toBe('app.language')
            ->and(__('app.appearance'))->not->toBe('app.appearance');
    }
});

/**
 * Every leaf of a lang file as a dotted key, so two files can be compared by shape.
 *
 * @param  array<string, mixed>  $values
 * @return list<string>
 */
function iconsKeys(array $values, string $prefix = ''): array
{
    $keys = [];

    foreach ($values as $key => $value) {
        $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;

        if (is_array($value)) {
            $keys = [...$keys, ...iconsKeys($value, $path)];

            continue;
        }

        $keys[] = $path;
    }

    sort($keys);

    return $keys;
}

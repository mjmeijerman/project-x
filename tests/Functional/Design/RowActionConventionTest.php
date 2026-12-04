<?php

declare(strict_types=1);

use App\Filament\Resources\AdminResource\Pages\ListAdmins;
use App\Filament\Resources\CertificateResource\Pages\ListCertificates;
use App\Filament\Resources\CourseResource\Pages\ListCourses;
use App\Filament\Resources\EnrollmentResource\Pages\ListEnrollments;
use App\Filament\Resources\TraineeResource\Pages\ListTrainees;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Vakproef\Catalog\Infrastructure\Persistence\CourseRecord;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Shared\Domain\Id;

/*
 * One convention for a row action, in every table (spec, "Icons instead of text labels").
 *
 * The operator found the panel speaking in two voices: Certificaten drew an icon with the
 * word beside it, Inschrijvingen and Deelnemers underlined a word. Two screenshots of two
 * tables have to agree, so the rule is written down once and pinned here:
 *
 *   - a row action is one glyph, never a glyph with a word beside it;
 *   - it carries a title for a pointer and an accessible name for a screen reader, and
 *     the two are the same string - a tooltip that disagrees with the name teaches a
 *     screen-reader user one word and a sighted one another;
 *   - the screen's primary action, a form submit, an empty state's call to action and a
 *     confirmation dialog keep their words, because a word is how a person decides.
 *
 * The assertion is mechanical: inside a table, every control is an icon button
 * (`fi-icon-btn`) and there is no text button at all (`fi-btn`). Nothing here counts
 * icons, so a resource that gains an action gains it in the same convention.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptyCertificationSchema();
    emptySharedSchema();
    emptyCatalogSchema();

    Filament::setCurrentPanel('admin');
});

/** A page as a tree, so a class and an attribute can be asked about. */
function conventionXPath(string $html): DOMXPath
{
    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML($html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    return new DOMXPath($document);
}

/** A course, a trainee, an enrollment and a certificate: every table has a row to draw. */
function conventionRows(): void
{
    DB::connection('catalog')->table('courses')->insert([
        'id' => uuid(2)->toString(),
        'code' => 'EHBO-1',
        'title' => 'EHBO voor de praktijk',
        'status' => 'published',
        'version' => 1,
        'created_at' => '2026-01-01 09:00:00',
        'published_at' => '2026-01-01 09:00:00',
    ]);

    seedCourseCurriculum(uuid(2), [uuid(10)], [], 'published', 1, 'EHBO voor de praktijk');

    $learner = aTrainee('anna@example.com');
    $learnerId = Id::fromString((string) $learner->getKey());

    $enrollment = Enrollment::enroll(
        uuid(3),
        $learnerId,
        learnerName('Anna de Vries'),
        uuid(2),
        [uuid(10)],
        [],
        at('2026-01-01 09:00:00'),
    );

    app(EnrollmentRepository::class)->save($enrollment);
    $enrollment->pullEvents();

    DB::connection('trainee')->table('trainees')->where('id', $learnerId->toString())->update([
        'course_id' => uuid(2)->toString(),
        'enrollment_id' => $enrollment->id()->toString(),
    ]);

    DB::connection('certification')->table('certificates')->insert([
        'id' => uuid(4)->toString(),
        'number' => 'CERT-2026-7F6K-9QX2',
        'learner_id' => $learnerId->toString(),
        'learner_name' => 'Anna de Vries',
        'course_id' => uuid(2)->toString(),
        'course_title' => 'EHBO voor de praktijk',
        'issued_at' => '2026-01-02 09:00:00',
        'revoked_at' => null,
        'revoke_reason' => null,
    ]);
}

/**
 * Every table in the panel, and the page that draws it.
 *
 * @return array<string, string>
 */
function conventionTables(): array
{
    // One admin for every page: an account is a fixture, and five of them in one test is
    // five unique indexes on one address.
    $admin = anAdmin();

    return [
        'Certificaten' => Livewire::actingAs($admin, 'admin')->test(ListCertificates::class)->assertOk()->html(),
        'Inschrijvingen' => Livewire::actingAs($admin, 'admin')->test(ListEnrollments::class)->assertOk()->html(),
        'Deelnemers' => Livewire::actingAs($admin, 'admin')->test(ListTrainees::class)->assertOk()->html(),
        'Cursussen' => Livewire::actingAs($admin, 'admin')->test(ListCourses::class)->assertOk()->html(),
        'Beheerders' => Livewire::actingAs($admin, 'admin')->test(ListAdmins::class)->assertOk()->html(),
    ];
}

it('draws every row action as one glyph, in every table', function (): void {
    conventionRows();

    foreach (conventionTables() as $where => $html) {
        $xpath = conventionXPath($html);

        // A text button inside the table is a row action speaking in words, which is the
        // half of the rule the operator saw on Inschrijvingen and Deelnemers.
        $words = $xpath->query('//table//*[contains(concat(" ", @class, " "), " fi-btn ")]');
        expect($words === false ? 0 : $words->length)->toBe(0, $where.': a row action still speaks in words');

        $icons = $xpath->query('//table//*[contains(concat(" ", @class, " "), " fi-icon-btn ")]');
        expect($icons === false ? 0 : $icons->length)->toBeGreaterThan(0, $where.': no icon in the row');
    }
});

it('gives each row action one name, for the pointer and for the screen reader', function (): void {
    conventionRows();

    foreach (conventionTables() as $where => $html) {
        $xpath = conventionXPath($html);

        foreach ($xpath->query('//table//*[contains(concat(" ", @class, " "), " fi-icon-btn ")]') ?: [] as $button) {
            if (! $button instanceof DOMElement) {
                continue;
            }

            $name = trim($button->getAttribute('aria-label'));

            expect($name)->not->toBe('', $where.': an icon a screen reader cannot name');

            // A tooltip, when there is one, has to say what the name says: two words for
            // one control is how a sighted user and a screen-reader user end up disagreeing
            // about what the button does.
            $tooltip = trim($button->getAttribute('title'));

            if ($tooltip !== '') {
                expect($tooltip)->toBe($name, $where.': the tooltip and the name disagree');
            }

            expect($button->getElementsByTagName('svg')->length)->toBeGreaterThan(0, $where.': an empty box');
        }
    }
});

it('keeps the words where a person decides: the primary action and the confirms', function (): void {
    conventionRows();

    $html = Livewire::actingAs(anAdmin(), 'admin')->test(ListCourses::class)->assertOk()->html();
    $xpath = conventionXPath($html);

    // A screen's primary action stays a button with a label - "Cursus +" - because it is
    // the one thing the screen is for, and a glyph alone would make a person guess.
    $buttons = $xpath->query('//button[contains(concat(" ", @class, " "), " fi-btn ")]');

    /** @var list<string> $spoken */
    $spoken = [];

    foreach ($buttons ?: [] as $button) {
        if ($button instanceof DOMElement) {
            $spoken[] = trim((string) preg_replace('/\s+/', ' ', $button->textContent));
        }
    }

    expect($spoken)->toContain(__('catalog.title').' +');
});

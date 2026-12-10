<?php

declare(strict_types=1);

use Vakproef\Shared\Domain\Translation\Locale;
use Vakproef\Shared\Domain\Translation\TranslationKey;
use Vakproef\Shared\Infrastructure\Http\VisitorPreferences;
use Vakproef\Shared\Infrastructure\Translation\TranslationOverrideWriter;

/*
 * Who built the product, said on the pages a person actually reads.
 *
 * The credit is one line in the footer, and the assertions here are the ways it can be
 * wrong: it can be missing from a page a learner or a visitor sees, it can lose the link
 * that makes it a credit, it can leak into a screen that is not selling the product at
 * all, and it can read in the wrong language - a learner who switched to English meets an
 * English line, not a Dutch one under an English footer.
 *
 * The footer is `.shell-footer`, the brand line's own element, and the credit is a second
 * line in it: the instance stays the subject of its own footer.
 */

beforeEach(function (): void {
    emptyCatalogSchema();
    emptyEnrollmentSchema();
    emptyTraineeSchema();
    emptySharedSchema();

    app()->setLocale('nl');
});

const CREDIT_URL = 'https://markmeijerman.nl';

/** The shipped line, anchor and all, so a test that compares the page to the key is honest. */
function creditLine(): string
{
    return (string) __('trainee.shell.credit');
}

it('ships the credit as one value: the sentence around a real anchor', function (): void {
    // One value, so the name cannot drift away from the link it belongs to, and an anchor
    // a reader can open in a new tab without handing the page a handle on this one.
    expect(creditLine())
        ->toContain('Gebouwd door <a href="'.CREDIT_URL.'" target="_blank" rel="noopener noreferrer">Mark Meijerman</a>');

    app()->setLocale('en');

    expect(creditLine())
        ->toContain('Built by <a href="'.CREDIT_URL.'" target="_blank" rel="noopener noreferrer">Mark Meijerman</a>');
});

it('credits the builder on the front door, in the footer, under the brand line', function (): void {
    $response = $this->get('/');

    $response->assertOk()
        ->assertSee(creditLine(), false)
        ->assertSee('href="'.CREDIT_URL.'"', false)
        ->assertSee('rel="noopener noreferrer"', false);

    $html = (string) $response->getContent();

    $footerStart = strpos($html, '<footer class="shell-footer">');
    $footerEnd = strpos($html, '</footer>');
    $brand = strpos($html, __('app.staff'));
    $credit = strpos($html, 'Gebouwd door');

    expect($footerStart)->not->toBeFalse()
        ->and($footerEnd)->not->toBeFalse()
        ->and($credit)->not->toBeFalse()
        // Inside the footer the page already had, after the brand and its door.
        ->and((int) $credit)->toBeGreaterThan((int) $footerStart)
        ->and((int) $credit)->toBeGreaterThan((int) $brand)
        ->and((int) $credit)->toBeLessThan((int) $footerEnd)
        // One footer, one credit: a second copy is a second answer to one question.
        ->and(substr_count($html, CREDIT_URL))->toBe(1);
});

it('credits the builder in the footer a learner reads, and keeps the brand line', function (): void {
    $trainee = aTrainee();

    $this->actingAs($trainee, 'trainee')
        ->get(route('learner.courses.index'))
        ->assertOk()
        ->assertSee(__('trainee.shell.footer', ['brand' => 'Vakproef']))
        ->assertSee(creditLine(), false)
        ->assertSee('href="'.CREDIT_URL.'"', false);
});

it('credits the builder in the footer a visitor without an account reads', function (): void {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee(creditLine(), false)
        ->assertSee('href="'.CREDIT_URL.'"', false);
});

it('reads in the visitor\'s own language', function (): void {
    $english = 'Built by <a href="'.CREDIT_URL.'" target="_blank" rel="noopener noreferrer">Mark Meijerman</a>';

    $this->withCookie(VisitorPreferences::LOCALE_COOKIE, 'en')
        ->get('/')
        ->assertOk()
        ->assertSee($english, false)
        ->assertDontSee('Gebouwd door', false)
        ->assertSee('href="'.CREDIT_URL.'"', false);

    $this->withCookie(VisitorPreferences::LOCALE_COOKIE, 'en')
        ->get(route('login'))
        ->assertOk()
        ->assertSee($english, false)
        ->assertDontSee('Gebouwd door', false);
});

it('keeps the credit out of the panel, which is not selling the product', function (): void {
    $this->actingAs(anAdmin(), 'admin')
        ->get('/admin')
        ->assertOk()
        ->assertDontSee(CREDIT_URL, false)
        ->assertDontSee('Mark Meijerman', false);
});

it('keeps the credit out of a certificate, which is a certificate', function (): void {
    // The public verification page names the certificate number and nothing else: an
    // employer holding a reference reads a document, not a brochure.
    $html = (string) $this->get('/certificates/BESTAAT-NIET')->getContent();

    expect($html)->not->toContain(CREDIT_URL)
        ->and($html)->not->toContain('Mark Meijerman');
});

it('lets an admin translate the line without letting it put markup on the page', function (): void {
    // An override is text and the panel's translation form is a textarea, so rendering an
    // override as markup is the hole the style editor already refuses to open. The shipped
    // anchor is the only tag this line promotes: an override that spells its own tag shows
    // as words instead of running.
    app(TranslationOverrideWriter::class)->set(
        Locale::fromString('nl'),
        TranslationKey::fromString('trainee.shell.credit'),
        'Gemaakt door <script>alert(1)</script> <a href="https://evil.example">Mark Meijerman</a>',
    );

    $html = (string) $this->get('/')->assertOk()->getContent();

    expect($html)->not->toContain('<script>alert(1)</script>')
        ->and($html)->not->toContain('href="https://evil.example"')
        ->and($html)->toContain('Gemaakt door')
        // Escaped, not promoted: the words survive and the tag stays text.
        ->and($html)->toContain('&lt;script&gt;');
});

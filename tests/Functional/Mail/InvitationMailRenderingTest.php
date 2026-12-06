<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Vakproef\Shared\Application\CorrelationContext;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Event\AppearanceChangeRequested;
use Vakproef\Shared\Domain\Instance\Instance;
use Vakproef\Shared\Domain\Theme\ThemeTokens;
use Vakproef\Trainee\Domain\Event\TraineeInvitationRequested;
use Vakproef\Trainee\Infrastructure\Mail\InvitationMail;

/*
 * The invitation is part of the product (ADR-0007, item 6g).
 *
 * What these two tests hold it to:
 *
 * 1. every mail renders in both locales, carries the instance's logo and primary colour,
 *    has a plain-text part that says the same thing, and leaves no `:token` or `{{ }}`
 *    unsubstituted - a half-rendered mail is what a recipient sees as ":brand".
 * 2. a colour or logo saved a moment ago is in the *next* mail, with no restart: the
 *    token set is resolved per send, not captured when the mailer was built.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptyCatalogSchema();
    emptySharedSchema();

    Storage::fake('public');
    Mail::fake();
});

/**
 * Save an appearance, the way the panel does: one intent event through the write path.
 * The mail reads what this wrote, which is the point of the second test.
 *
 * @param  array<string, mixed>  $overrides
 */
function saveAppearance(array $overrides = []): void
{
    $shipped = ThemeTokens::fromArray((array) config('theme'));

    app(CorrelationContext::class)->start();

    app(EventDispatcher::class)->dispatch(
        new AppearanceChangeRequested(
            uuid(97),
            at('2026-01-01 08:55:00'),
            app(Instance::class)->slug,
            ThemeTokens::fromArray(array_merge($shipped->toArray(), $overrides)),
        ),
    );
}

/**
 * An invitation, sent the way the domain sends one, so the mailable under test is the
 * one the app really builds.
 */
function sendInvitation(string $locale = 'nl', string $email = 'anna@example.com', int $id = 91): InvitationMail
{
    app()->setLocale($locale);

    app(EventDispatcher::class)->dispatch(new TraineeInvitationRequested(
        uuid($id + 1000),
        at('2026-01-01 09:00:00'),
        uuid($id),
        'Anna de Vries',
        $email,
        uuid($id + 100),
        uuid($id + 200),
        'Reanimatie bij kinderen',
    ));

    $mail = Mail::sent(InvitationMail::class)->last();

    expect($mail)->toBeInstanceOf(InvitationMail::class);

    /** @var InvitationMail $mail */
    return $mail;
}

it('renders the invitation in both languages, with the logo, the primary colour and a text part', function (string $locale): void {
    Storage::disk('public')->put('brand/vakproef1/logo-128.png', 'png');

    saveAppearance(['logo' => 'brand/vakproef1/logo-128.png']);

    $mail = sendInvitation($locale);

    $html = $mail->render();

    $tokens = $mail->tokens;

    // The logo, at the instance's own height, in the instance's own colour.
    expect($html)->toContain($mail->logoUrl ?? '')
        ->and($html)->toContain('height="'.$tokens->logoHeight.'"')
        ->and($html)->toContain($tokens->colour('primary', 'light'))
        ->and($html)->toContain($tokens->radius.'px')
        // The font stack carries quotes; Blade escapes them in the attribute, and the
        // client's HTML parser turns them back into the CSS it needs.
        ->and(html_entity_decode($html, ENT_QUOTES))->toContain(ThemeTokens::FONT_STACKS[$tokens->fontStack]);

    // Dark clients get the instance's dark palette, not an inversion.
    expect($html)->toContain('prefers-color-scheme: dark')
        ->and($html)->toContain($tokens->colour('background', 'dark'));

    // Inline styles carry the mail on their own: a client that drops the <style> block
    // still gets the light mail, in the instance's colours.
    expect($html)->toContain($tokens->colour('background', 'light'))
        ->and($html)->toContain($tokens->colour('text', 'light'));

    // Nothing left unrendered - neither a translation placeholder nor a Blade tag.
    expect($html)->not->toContain(':brand')
        ->and($html)->not->toContain(':name')
        ->and($html)->not->toContain(':moment')
        ->and($html)->not->toContain(':host')
        ->and($html)->not->toContain('{{');

    // The link is a button and a readable line of text, because buttons get stripped.
    expect($html)->toContain($mail->url)
        ->and(substr_count($html, $mail->url))->toBeGreaterThan(1);

    // The plain-text part says the same thing, and names the instance that sent it.
    $text = view('mail.trainee-invitation-text', $mail->buildViewData())->render();

    expect($text)->toContain($mail->url)
        ->and($text)->toContain($mail->traineeName)
        ->and($text)->toContain(__('trainee.invitation.cta'))
        ->and($text)->toContain($mail->brand)
        ->and($text)->not->toContain('{{')
        ->and($text)->not->toContain(':brand')
        ->and($text)->not->toContain('<');
})->with(['nl', 'en']);

it('reflects an appearance saved a second ago in the next mail, without a restart', function (): void {
    $first = sendInvitation();

    expect($first->render())->not->toContain('#123456');

    // What the admin's Save does: one appearance change through the write path.
    saveAppearance(['primary' => '#123456']);

    $second = sendInvitation('nl', 'tweede@example.com', 94);

    // Two mails, so the second one is really the second one.
    expect(Mail::sent(InvitationMail::class))->toHaveCount(2);

    expect($second->render())->toContain('#123456')
        ->and($second->tokens->brandColour('primary', 'light'))->toBe('#123456');
});

<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Mail;
use Vakproef\Shared\Infrastructure\Mail\TwoFactorCodeMail;

/*
 * The code mail, as the recipient's client draws it.
 *
 * The mail exists for one sentence - "the six digits are 123456" - and the flow test
 * above cannot see whether that sentence survived the view: it stops at the port. This
 * test renders the two parts the mailable actually ships and reads them as a person
 * would:
 *
 * 1. the digits are *text* in the HTML part, not a style string: a `@php` variable that
 *    shadows the mailable's `$code` printed `margin:0 0 16px;...` where the code
 *    belongs, and the mail contained no code at all.
 * 2. every colour is the instance's own token, foreground and surface both: the head
 *    declares `light dark`, so a paragraph with no colour is painted by the client -
 *    which is white on white, the "witte pagina" the operator saw.
 * 3. the plain-text part still carries the digits, once.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptySharedSchema();

    Mail::fake();
});

/**
 * The mail the app really sends: the enrolment flow through the real mailer, so the
 * mailable under test is the one a trainee receives.
 */
function emailedCode(): TwoFactorCodeMail
{
    $trainee = aTrainee();

    test()->actingAsWithoutSecondFactor($trainee, 'trainee')
        ->get('/mijn-cursussen')
        ->assertRedirect(route('two_factor.show'));

    test()->get(route('two_factor.enrol.choose'))->assertOk();

    test()->post(route('two_factor.enrol.email'))->assertRedirect(route('two_factor.enrol.email.show'));

    $mail = Mail::sent(TwoFactorCodeMail::class)->last();

    expect($mail)->toBeInstanceOf(TwoFactorCodeMail::class);

    /** @var TwoFactorCodeMail $mail */
    return $mail;
}

/**
 * Every paragraph's text, tags stripped, the way a client shows it.
 */
function paragraphs(string $html): string
{
    preg_match_all('/<p\b[^>]*>(.*?)<\/p>/s', $html, $matches);

    return implode("\n", array_map(
        static fn (string $paragraph): string => trim(html_entity_decode(strip_tags($paragraph), ENT_QUOTES)),
        $matches[1],
    ));
}

it('sends the digits as text, in the instance\'s own colours, in both parts', function (): void {
    $mail = emailedCode();

    $code = $mail->code;

    expect($code)->toMatch('/^\d{6}$/');

    $html = $mail->render();
    $text = paragraphs($html);

    // The digits are what the reader sees, and they are there once.
    expect($text)->toContain($code)
        ->and(substr_count($text, $code))->toBe(1);

    // No style leaked into the text: the bug printed the CSS string where the code goes.
    expect($text)->not->toContain('margin:0')
        ->and($text)->not->toContain('font-family')
        ->and($text)->not->toContain('letter-spacing');

    // The paragraph that holds the digits is the styled one, and it carries both the
    // text colour and the surface from the instance's tokens - not a literal, and not
    // the client's default, which is white on white in a dark client.
    expect($html)->toContain('>'.$code.'</p>')
        ->and($html)->toContain('color:'.$mail->tokens->colour('text', 'light').';')
        ->and($html)->toContain($mail->tokens->colour('background', 'light'))
        ->and($html)->toContain($mail->tokens->colour('text', 'light'))
        ->and($html)->not->toContain(':brand')
        ->and($html)->not->toContain('{{');

    // The same code in the plain-text part, once, and no markup in it.
    $plain = view('mail.two-factor-code-text', $mail->buildViewData())->render();

    expect(substr_count($plain, $code))->toBe(1)
        ->and($plain)->not->toContain('<')
        ->and($plain)->not->toContain('{{')
        ->and($plain)->not->toContain(':brand');
});

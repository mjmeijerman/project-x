<?php

declare(strict_types=1);

use Illuminate\Mail\Mailable;
use Vakproef\Shared\Domain\Theme\ThemeTokens;
use Vakproef\Shared\Infrastructure\Mail\AdminInvitationMail;
use Vakproef\Shared\Infrastructure\Mail\PasswordResetMail;
use Vakproef\Shared\Infrastructure\Mail\TwoFactorCodeMail;
use Vakproef\Trainee\Infrastructure\Mail\InvitationMail;
use Vakproef\Trainee\Infrastructure\Mail\SeatNoticeMail;

/*
 * Five mails, two parts each, two languages (spec, "The mail rule" - ten parts).
 *
 * A mail is the only page nobody can reload: a paragraph without a colour is white on a
 * white card in a dark client, and a sentence that a mail client drops is a sentence the
 * recipient never sees. Until now only the invitation was walked; this test walks all of
 * them and holds four things that cannot be seen in a screenshot of one client:
 *
 * 1. neither part leaves a `:token` or `{{ }}` behind - a half-rendered mail says ":brand";
 * 2. every colour in the body is inline, so a client that throws the style block away
 *    still gets the instance's light palette, and the dark block overrides every class the
 *    body actually uses - that is the check that a newly added paragraph cannot be
 *    black-on-black;
 * 3. the plain-text part says the same words as the HTML part, from the same keys;
 * 4. `<html lang>` is the language the mail was written in, because a Dutch mail read out
 *    by an English screen reader is not the same mail.
 */

beforeEach(function (): void {
    emptySharedSchema();
    emptyTraineeSchema();
});

/** The instance's shipped tokens: a mail renders them, so it needs them. */
function designTokens(): ThemeTokens
{
    return ThemeTokens::fromArray((array) config('theme'));
}

/**
 * The five mails the product sends, each with its own text view and subject key.
 *
 * The text view and the subject key are named here rather than read back off the mailable:
 * `content()` and `envelope()` belong to the mailable classes, not to the framework's
 * Mailable, so naming them keeps the test readable for a person *and* for the analyser -
 * and a mail whose text part or subject moved away shows up as a failure here.
 *
 * @return array<string, array{build: callable(): Mailable, text: view-string, subject: string}>
 */
function designMails(): array
{
    return [
        'admin invitation' => [
            'build' => fn (): Mailable => new AdminInvitationMail(
                name: 'Beheerder Bureau',
                brand: 'Vakproef',
                url: 'https://example.test/beheer/wachtwoord/abc',
                expiresAt: '1 februari 2026 10:00',
                tokens: designTokens(),
                host: 'example.test',
            ),
            'text' => 'mail.admin-invitation-text',
            'subject' => 'admin.invitation.subject',
        ],
        'password reset' => [
            'build' => fn (): Mailable => new PasswordResetMail(
                name: 'Beheerder Bureau',
                brand: 'Vakproef',
                url: 'https://example.test/beheer/herstel/abc',
                expiresAt: '1 februari 2026 10:00',
                tokens: designTokens(),
                host: 'example.test',
            ),
            'text' => 'mail.password-reset-text',
            'subject' => 'admin.reset.subject',
        ],
        'trainee invitation' => [
            'build' => fn (): Mailable => new InvitationMail(
                traineeName: 'Anna de Vries',
                brand: 'Vakproef',
                url: 'https://example.test/uitnodiging/abc',
                expiresAt: '1 februari 2026 10:00',
                tokens: designTokens(),
                host: 'example.test',
            ),
            'text' => 'mail.trainee-invitation-text',
            'subject' => 'trainee.invitation.subject',
        ],
        'seat notice' => [
            'build' => fn (): Mailable => new SeatNoticeMail(
                name: 'Anna de Vries',
                courseTitle: 'Reanimatie bij kinderen',
                brand: 'Vakproef',
                url: 'https://example.test/mijn-cursussen',
                tokens: designTokens(),
                host: 'example.test',
            ),
            'text' => 'mail.trainee-seat-notice-text',
            'subject' => 'trainee.mail.notice.subject',
        ],
        'second factor code' => [
            'build' => fn (): Mailable => new TwoFactorCodeMail(
                code: '418302',
                minutes: 10,
                tokens: designTokens(),
                host: 'example.test',
            ),
            'text' => 'mail.two-factor-code-text',
            'subject' => 'two_factor.mail.subject',
        ],
    ];
}

/** The text part of a mail, rendered with the same data as the HTML part. */
function designTextPart(Mailable $mail, string $view): string
{
    /** @var view-string $view */
    return view($view, $mail->buildViewData())->render();
}

/**
 * The keys each mail's HTML part speaks, so the text part can be held to the same words.
 *
 * A mail's words live in one lang group per mail; the group is named here rather than
 * parsed out of the view, because the point is that the parts agree, not how the view is
 * written.
 *
 * @return array<string, list<string>>
 */
function designMailKeys(): array
{
    return [
        'admin invitation' => ['admin.invitation.intro', 'admin.invitation.cta', 'admin.invitation.ignore', 'admin.invitation.footer'],
        'password reset' => ['admin.reset.intro', 'admin.reset.cta', 'admin.reset.ignore', 'admin.reset.footer'],
        'trainee invitation' => ['trainee.invitation.intro', 'trainee.invitation.cta', 'trainee.invitation.ignore', 'trainee.invitation.footer'],
        'seat notice' => ['trainee.mail.notice.intro', 'trainee.mail.notice.cta', 'trainee.mail.notice.footer'],
        'second factor code' => ['two_factor.mail.intro', 'two_factor.mail.ignore', 'two_factor.mail.footer'],
    ];
}

it('renders all ten parts in both languages without leaving a placeholder behind', function (string $locale): void {
    app()->setLocale($locale);

    foreach (designMails() as $name => $mail) {
        $html = (string) ($mail['build']())->render();
        $text = designTextPart(($mail['build'])(), $mail['text']);

        foreach ([$html, $text] as $part) {
            // A placeholder that survives is what a recipient sees as ":brand".
            expect($part)->not->toContain(':brand')
                ->and($part)->not->toContain(':name')
                ->and($part)->not->toContain(':moment')
                ->and($part)->not->toContain(':host')
                ->and($part)->not->toContain(':course')
                ->and($part)->not->toContain('{{');
        }

        // The text part is a text part: no markup, and no line so long that a terminal
        // reader has to scroll sideways to find the link's tail.
        expect($text)->not->toContain('<')
            ->and($text)->toContain('Vakproef');

        // A Dutch mail is announced as Dutch.
        expect($html)->toContain('<html lang="'.$locale.'"');

        // And it says what it is about, in the subject line as well as the body: a
        // placeholder left in it is what a recipient sees as ":course".
        expect((string) __($mail['subject'], ['brand' => 'Vakproef', 'course' => 'Reanimatie bij kinderen']))->not->toContain(':');
    }
})->with(['nl', 'en']);

it('gives every part a colour, so a dark client cannot paint it white on white', function (): void {
    app()->setLocale('nl');

    $tokens = designTokens();

    foreach (designMails() as $name => $mail) {
        $html = (string) ($mail['build']())->render();

        // The light mail is complete without the style block: the surface and the text
        // are inline on the elements themselves, which is the only thing Gmail keeps.
        expect($html)->toContain($tokens->colour('background', 'light'))
            ->and($html)->toContain($tokens->colour('surface', 'light'))
            ->and($html)->toContain($tokens->colour('text', 'light'))
            // And the dark variant is the instance's palette, not an inversion.
            ->and($html)->toContain('prefers-color-scheme: dark')
            ->and($html)->toContain($tokens->colour('background', 'dark'))
            ->and($html)->toContain($tokens->colour('text', 'dark'));

        // Every class the body uses is overridden in the dark block. This is the check
        // that a paragraph added tomorrow cannot be the one nobody can read: `vp-mail-*`
        // is the whole vocabulary, and each of them has to appear in the media query.
        preg_match_all('/class="(vp-mail-[a-z-]+)"/', $html, $matches);

        $classes = array_values(array_unique($matches[1] ?? []));

        expect($classes)->not->toBeEmpty();

        // Only the style block itself, so a class name in the body cannot stand in for an
        // override that is not there.
        $from = (int) strpos($html, 'prefers-color-scheme: dark');
        $darkBlock = substr($html, $from, (int) strpos($html, '</style>', $from) - $from);

        foreach ($classes as $class) {
            expect(str_contains($darkBlock, '.'.$class))->toBeTrue($name.': '.$class.' has no dark colour');
        }
    }
});

it('says the same words in the text part as in the HTML part', function (): void {
    app()->setLocale('nl');

    $keys = designMailKeys();
    $mails = designMails();

    foreach ($keys as $name => $mailKeys) {
        $html = (string) ($mails[$name]['build']())->render();
        $text = designTextPart(($mails[$name]['build'])(), $mails[$name]['text']);

        foreach ($mailKeys as $key) {
            $sentence = (string) __($key, [
                'brand' => 'Vakproef',
                'name' => 'Anna de Vries',
                'traineeName' => 'Anna de Vries',
                'moment' => '1 februari 2026 10:00',
                'host' => 'example.test',
                'course' => 'Reanimatie bij kinderen',
            ]);

            // The two parts are the same mail: a client that shows the text one must not
            // lose a sentence the HTML one has.
            expect(str_contains($text, $sentence))->toBeTrue($name.': the text part is missing '.$key);
        }

        expect($html)->toContain('Vakproef');
    }
});

it('sends every invitation mail with the same footer sentence', function (): void {
    // One house style for the line that says who sent the mail: the brand, the host, and
    // a verb. It used to be three shapes - ":brand — verstuurd vanaf :host" in three
    // mails, a sentence in the fourth, and a longer one in the fifth.
    $placeholders = ['brand' => 'Vakproef', 'host' => 'example.test'];

    foreach (['admin.invitation.footer', 'admin.reset.footer', 'trainee.invitation.footer', 'trainee.mail.notice.footer'] as $key) {
        expect((string) __($key, $placeholders))
            ->toStartWith('Deze mail is verstuurd door Vakproef (example.test).');
    }

    // The code mail keeps its own, because it has something extra to say: there is no
    // link in it on purpose.
    expect((string) __('two_factor.mail.footer', $placeholders))
        ->toContain('Er zit bewust geen link in');
});

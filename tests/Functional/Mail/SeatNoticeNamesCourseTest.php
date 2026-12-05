<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Mail;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Trainee\Domain\Event\TraineeInvitationRequested;
use Vakproef\Trainee\Infrastructure\Mail\SeatNoticeMail;

/*
 * The seat notice names the course.
 *
 * A course was handed over to somebody who can already sign in, and the mail said
 * "there is a course ready for you" without saying which one: the reader had to open
 * the product to find out what they had been given. So the course's name is in the
 * subject, in the page title, in the first sentence of the body and in the text part -
 * everywhere the mail says what it is about.
 *
 * And it is escaped where it is HTML. A course title is typed by an admin, in a panel
 * that does not allow markup: a title that contains markup must arrive as characters,
 * not as an image tag with an event handler.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptyCatalogSchema();
    emptySharedSchema();

    Mail::fake();
});

/**
 * The notice the panel's invite action produces, with the title the action had in hand.
 *
 * The whole chain runs - intent, listener, command, handler, mailer - because the part
 * that was missing is the argument passing between them, not the mail's template.
 */
function noticeFor(string $courseTitle, int $seed = 1): SeatNoticeMail
{
    aTrainee('anna@example.com', 'een-heel-lang-wachtwoord');

    app(EventDispatcher::class)->dispatch(new TraineeInvitationRequested(
        uuid($seed + 1000),
        at('2026-01-01 09:00:00'),
        uuid($seed + 2000),
        'Anna de Vries',
        'anna@example.com',
        uuid($seed),
        uuid($seed + 100),
        $courseTitle,
    ));

    $mail = Mail::sent(SeatNoticeMail::class)->last();

    expect($mail)->toBeInstanceOf(SeatNoticeMail::class);

    /** @var SeatNoticeMail $mail */
    return $mail;
}

/** The text part of a mail, rendered with the data the mailable built. */
function noticeText(SeatNoticeMail $mail): string
{
    return (string) view('mail.trainee-seat-notice-text', $mail->buildViewData())->render();
}

it('names the course in the subject and in both parts, in Dutch', function (): void {
    app()->setLocale('nl');

    $mail = noticeFor('Reanimatie bij kinderen');

    $html = (string) $mail->render();
    $text = noticeText($mail);
    $subject = $mail->envelope()->subject;

    expect($subject)->toContain('Reanimatie bij kinderen')
        ->and($html)->toContain('Reanimatie bij kinderen')
        ->and($text)->toContain('Reanimatie bij kinderen');

    // The subject is a sentence, not a key: no placeholder survives, and the instance's
    // own name is in it too, because the reader has accounts at more than one place.
    expect($subject)->not->toContain(':')
        ->and($html)->not->toContain(':course')
        ->and($text)->not->toContain(':course');
});

it('names the course in the subject and in both parts, in English', function (): void {
    app()->setLocale('en');

    $mail = noticeFor('Paediatric resuscitation');

    $html = (string) $mail->render();
    $text = noticeText($mail);
    $subject = $mail->envelope()->subject;

    expect($subject)->toContain('Paediatric resuscitation')
        ->and($html)->toContain('Paediatric resuscitation')
        ->and($text)->toContain('Paediatric resuscitation');

    expect($subject)->not->toContain(':')
        ->and($html)->not->toContain(':course')
        ->and($text)->not->toContain(':course');
});

it('shows a title that looks like markup as characters, in the HTML part', function (): void {
    app()->setLocale('nl');

    $title = '<img src=x onerror=alert(1)>';

    $mail = noticeFor($title);

    $html = (string) $mail->render();

    // Escaped, once, and not stripped: the admin typed those characters and the reader
    // is entitled to see what was typed instead of a broken remnant.
    expect($html)->toContain('&lt;img src=x onerror=alert(1)&gt;')
        ->and($html)->not->toContain('<img src=x')
        ->and($html)->toContain('onerror=alert(1)&gt;');

    // The subject is a header, not markup: there it travels as the characters it is.
    expect($mail->envelope()->subject)->toContain($title);
});

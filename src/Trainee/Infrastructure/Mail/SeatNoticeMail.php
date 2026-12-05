<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Infrastructure\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Vakproef\Shared\Domain\Theme\ThemeTokens;

/**
 * The tokenless notice: a course was added to an account that already works.
 *
 * Deliberately not an invitation. There is no link that changes anything, so a
 * forwarded copy of this mail grants nobody access - which is the property a
 * set-password link has and this one must not have.
 *
 * It names the course, in the subject and in both bodies. A notice that says a course is
 * ready without saying which one is a mail a person has to open the product to
 * understand, and the seat was handed over by somebody who knew the name.
 */
final class SeatNoticeMail extends Mailable
{
    public function __construct(
        public string $name,
        public string $courseTitle,
        public string $brand,
        public string $url,
        public ThemeTokens $tokens,
        public ?string $logoUrl = null,
        public ?string $host = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('trainee.mail.notice.subject', ['brand' => $this->brand, 'course' => $this->courseTitle]),
            from: new Address((string) config('mail.from.address'), (string) config('mail.from.name')),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.trainee-seat-notice',
            text: 'mail.trainee-seat-notice-text',
        );
    }
}

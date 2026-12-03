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
 */
final class SeatNoticeMail extends Mailable
{
    public function __construct(
        public string $name,
        public string $brand,
        public string $url,
        public ThemeTokens $tokens,
        public ?string $logoUrl = null,
        public ?string $host = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('trainee.mail.notice.subject', ['brand' => $this->brand]),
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

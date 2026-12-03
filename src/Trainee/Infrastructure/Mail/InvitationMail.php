<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Infrastructure\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The one mail this context sends: a link, and who sent it.
 *
 * No password, no temporary password, no "your account is: ...". The only secret in it
 * is the token, which is single-use and dies on the page it opens.
 */
final class InvitationMail extends Mailable
{
    public function __construct(
        public string $traineeName,
        public string $brand,
        public string $url,
        public string $expiresAt,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('trainee.invitation.subject', ['brand' => $this->brand]),
            from: new Address((string) config('mail.from.address'), (string) config('mail.from.name')),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.trainee-invitation');
    }
}

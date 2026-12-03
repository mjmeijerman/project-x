<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Infrastructure\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Vakproef\Shared\Domain\Theme\ThemeTokens;

/**
 * The one mail this context sends: a link, and who sent it.
 *
 * No password, no temporary password, no "your account is: ...". The only secret in it
 * is the token, which is single-use and dies on the page it opens.
 *
 * The mail is part of the product: it carries the instance's own tokens (logo, colours,
 * radius, font) rather than a fixed template, and it has a plain-text part that says the
 * same thing. The token set is passed in per send, not read from a singleton, so a
 * colour an admin saved a second ago is in the next mail (ADR-0007).
 */
final class InvitationMail extends Mailable
{
    public function __construct(
        public string $traineeName,
        public string $brand,
        public string $url,
        public string $expiresAt,
        public ThemeTokens $tokens,
        public ?string $logoUrl = null,
        public ?string $host = null,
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
        return new Content(
            view: 'mail.trainee-invitation',
            text: 'mail.trainee-invitation-text',
        );
    }
}

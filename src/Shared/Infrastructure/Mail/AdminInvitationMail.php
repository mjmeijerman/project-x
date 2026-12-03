<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Vakproef\Shared\Domain\Theme\ThemeTokens;

/**
 * The set-password mail for a new admin.
 *
 * The same card as the trainee invitation, and the same rule: the only secret in it is
 * a single-use token that dies on the page it opens.
 */
final class AdminInvitationMail extends Mailable
{
    public function __construct(
        public string $name,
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
            subject: __('admin.invitation.subject', ['brand' => $this->brand]),
            from: new Address((string) config('mail.from.address'), (string) config('mail.from.name')),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.admin-invitation',
            text: 'mail.admin-invitation-text',
        );
    }
}

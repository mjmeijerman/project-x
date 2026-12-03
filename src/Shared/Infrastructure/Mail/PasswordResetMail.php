<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Vakproef\Shared\Domain\Theme\ThemeTokens;

/**
 * The reset mail. Same card as the invitation, different sentence: nobody is being
 * onboarded here, somebody asked for a new password.
 */
final class PasswordResetMail extends Mailable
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
            subject: __('admin.reset.subject', ['brand' => $this->brand]),
            from: new Address((string) config('mail.from.address'), (string) config('mail.from.name')),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.password-reset',
            text: 'mail.password-reset-text',
        );
    }
}

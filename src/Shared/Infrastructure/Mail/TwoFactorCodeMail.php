<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Vakproef\Shared\Domain\Theme\ThemeTokens;

/**
 * The mail with the code in it.
 *
 * The code is the only secret, it is worth ten minutes and five attempts, and the mail
 * says so: a person who reads "this works until 14:32" knows whether the code in front
 * of them is the newest one. No link, on purpose - a link would sign somebody in on the
 * strength of a click, which is one factor wearing two hats.
 */
final class TwoFactorCodeMail extends Mailable
{
    public function __construct(
        public string $code,
        public int $minutes,
        public ThemeTokens $tokens,
        public ?string $logoUrl = null,
        public ?string $host = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('two_factor.mail.subject', ['brand' => $this->tokens->brand]),
            from: new Address((string) config('mail.from.address'), (string) config('mail.from.name')),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.two-factor-code',
            text: 'mail.two-factor-code-text',
        );
    }
}

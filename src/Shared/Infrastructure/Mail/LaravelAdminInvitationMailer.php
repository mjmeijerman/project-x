<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Mail;

use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Contracts\Routing\UrlGenerator;
use Vakproef\Shared\Application\Account\AdminInvitationMailer;
use Vakproef\Shared\Application\Appearance\CurrentAppearance;
use Vakproef\Shared\Domain\Account\AccountToken;
use Vakproef\Shared\Infrastructure\Theme\PublicLogo;

/**
 * Builds the set-password link from the route name, so the address in the mail is the
 * one this instance answers on in every environment.
 */
final readonly class LaravelAdminInvitationMailer implements AdminInvitationMailer
{
    public function __construct(
        private Mailer $mailer,
        private UrlGenerator $urls,
        private CurrentAppearance $appearance,
        private PublicLogo $logos,
    ) {}

    public function send(string $name, string $email, AccountToken $token, \DateTimeImmutable $expiresAt): void
    {
        $tokens = $this->appearance->tokens();

        $this->mailer
            ->to($email)
            ->send(new AdminInvitationMail(
                $name,
                $tokens->brand,
                $this->urls->route('admin.invitation.show', ['token' => $token->secret()]),
                $expiresAt->format('d-m-Y H:i'),
                $tokens,
                $this->logos->url($tokens->logo),
                (string) parse_url($this->urls->to('/'), PHP_URL_HOST),
            ));
    }
}

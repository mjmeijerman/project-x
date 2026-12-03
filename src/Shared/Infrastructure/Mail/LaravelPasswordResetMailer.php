<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Mail;

use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Contracts\Routing\UrlGenerator;
use Vakproef\Shared\Application\Account\PasswordResetMailer;
use Vakproef\Shared\Application\Appearance\CurrentAppearance;
use Vakproef\Shared\Domain\Account\AccountToken;
use Vakproef\Shared\Infrastructure\Theme\PublicLogo;

/**
 * The reset link, built from the route name so the mail is correct in every environment.
 */
final readonly class LaravelPasswordResetMailer implements PasswordResetMailer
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
            ->send(new PasswordResetMail(
                $name,
                $tokens->brand,
                $this->urls->route('password.reset.show', ['token' => $token->secret()]),
                $expiresAt->format('d-m-Y H:i'),
                $tokens,
                $this->logos->url($tokens->logo),
                (string) parse_url($this->urls->to('/'), PHP_URL_HOST),
            ));
    }
}

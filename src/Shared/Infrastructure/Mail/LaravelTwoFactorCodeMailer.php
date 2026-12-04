<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Mail;

use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Contracts\Routing\UrlGenerator;
use Vakproef\Shared\Application\Account\TwoFactorCodeMailer;
use Vakproef\Shared\Application\Appearance\CurrentAppearance;
use Vakproef\Shared\Infrastructure\Theme\PublicLogo;

/**
 * Sends the code mail with the instance's own brand, the same way the invitation and
 * reset mails do: no literal colours, no second idea of what the product is called.
 */
final readonly class LaravelTwoFactorCodeMailer implements TwoFactorCodeMailer
{
    public function __construct(
        private Mailer $mailer,
        private UrlGenerator $urls,
        private CurrentAppearance $appearance,
        private PublicLogo $logos,
    ) {}

    public function send(string $email, string $code, int $minutes): void
    {
        $tokens = $this->appearance->tokens();

        $this->mailer
            ->to($email)
            ->send(new TwoFactorCodeMail(
                $code,
                $minutes,
                $tokens,
                $this->logos->url($tokens->logo),
                (string) parse_url($this->urls->to('/'), PHP_URL_HOST),
            ));
    }
}

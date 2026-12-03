<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Infrastructure\Mail;

use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Contracts\Routing\UrlGenerator;
use Vakproef\Shared\Application\Appearance\CurrentAppearance;
use Vakproef\Trainee\Application\InvitationMailer;
use Vakproef\Trainee\Domain\InvitationToken;
use Vakproef\Trainee\Domain\Trainee;

/**
 * Renders the invitation and hands it to the configured mailer.
 *
 * The link is built from the route name, so the address a trainee clicks is the same
 * one the acceptance route answers on, in every environment - the only thing that
 * changes between a laptop and production is APP_URL.
 */
final readonly class LaravelInvitationMailer implements InvitationMailer
{
    public function __construct(
        private Mailer $mailer,
        private UrlGenerator $urls,
        private CurrentAppearance $appearance,
    ) {}

    public function send(Trainee $trainee, InvitationToken $token): void
    {
        $expiresAt = $trainee->invitationExpiresAt();

        $this->mailer
            ->to($trainee->email()->toString())
            ->send(new InvitationMail(
                $trainee->name(),
                $this->appearance->tokens()->brand,
                $this->urls->route('trainee.invitation.show', ['token' => $token->secret()]),
                $expiresAt === null ? '' : $expiresAt->format('d-m-Y H:i'),
            ));
    }
}

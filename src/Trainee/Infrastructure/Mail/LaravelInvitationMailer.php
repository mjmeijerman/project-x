<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Infrastructure\Mail;

use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Contracts\Routing\UrlGenerator;
use Vakproef\Shared\Application\Appearance\CurrentAppearance;
use Vakproef\Shared\Domain\Id;
use Vakproef\Shared\Infrastructure\Theme\PublicLogo;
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
        private PublicLogo $logos,
    ) {}

    public function sendSeatNotice(Trainee $trainee, Id $courseId, string $courseTitle): void
    {
        $tokens = $this->appearance->tokens();

        // The notice is about one course, so the link goes into that course and lands on
        // the lesson that is open - the first one, for a seat that was just handed over.
        // The reader has never seen this environment; sending them to a list of one course
        // to find the way in again is two presses that teach nothing.
        $url = $this->urls->route('learner.lessons.show', ['course' => $courseId->toString(), 'lesson' => 1]);

        $this->mailer
            ->to($trainee->email()->toString())
            ->send(new SeatNoticeMail(
                $trainee->name(),
                $courseTitle,
                $tokens->brand,
                $url,
                $tokens,
                $this->logos->url($tokens->logo),
                (string) parse_url($this->urls->to('/'), PHP_URL_HOST),
            ));
    }

    public function send(Trainee $trainee, InvitationToken $token): void
    {
        $expiresAt = $trainee->invitationExpiresAt();
        $tokens = $this->appearance->tokens();

        $this->mailer
            ->to($trainee->email()->toString())
            ->send(new InvitationMail(
                $trainee->name(),
                $tokens->brand,
                $this->urls->route('trainee.invitation.show', ['token' => $token->secret()]),
                $expiresAt === null ? '' : $expiresAt->format('d-m-Y H:i'),
                $tokens,
                // The mail client asks for this URL from outside, so it needs the
                // absolute one: a relative path in a mail is a broken image.
                $this->logos->url($tokens->logo),
                (string) parse_url($this->urls->to('/'), PHP_URL_HOST),
            ));
    }
}

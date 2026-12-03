<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Infrastructure\Persistence;

use Vakproef\Shared\Domain\Clock;
use Vakproef\Trainee\Application\Query\FindInvitation;
use Vakproef\Trainee\Application\Query\InvitationView;
use Vakproef\Trainee\Domain\InvitationToken;
use Vakproef\Trainee\Domain\TraineeRepository;

final readonly class RepositoryInvitationFinder implements FindInvitation
{
    public function __construct(
        private TraineeRepository $trainees,
        private Clock $clock,
    ) {}

    public function byToken(InvitationToken $token): ?InvitationView
    {
        $trainee = $this->trainees->byToken($token->hash());

        if ($trainee === null) {
            return null;
        }

        $state = match (true) {
            $trainee->status()->isActive() => InvitationView::USED,
            $trainee->isExpiredAt($this->clock->now()) => InvitationView::EXPIRED,
            default => InvitationView::READY,
        };

        return new InvitationView(
            $trainee->id()->toString(),
            $trainee->name(),
            $trainee->email()->toString(),
            $state,
            $trainee->invitationExpiresAt()?->format(\DATE_ATOM),
            // The seat the invitation reserved, so the page can hand the person to the
            // course they just joined instead of a list to find their way out of.
            $trainee->courseId()?->toString(),
        );
    }
}

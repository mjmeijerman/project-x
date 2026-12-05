<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application\Command;

use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Domain\Email;

/**
 * Dispatched by the listener on TraineeInvitationRequested, and by nothing else.
 *
 * The two ids are reserved by the caller: the account and the seat exist before the
 * link is mailed, so the fact event that follows can name both.
 */
final readonly class InviteTrainee implements Command
{
    public function __construct(
        public Id $traineeId,
        public string $name,
        public Email $email,
        public ?Id $courseId,
        public ?Id $enrollmentId,
        public \DateTimeImmutable $requestedAt,
        public ?string $courseTitle,
    ) {}

    public function commandName(): string
    {
        return 'trainee.invite_trainee';
    }
}

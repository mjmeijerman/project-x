<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application\Command;

use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Id;

/**
 * Dispatched by the listener on TraineePasswordResetRequested, and by nothing else.
 */
final readonly class ResetTraineePassword implements Command
{
    public function __construct(
        public Id $traineeId,
        public string $passwordHash,
        public \DateTimeImmutable $at,
    ) {}

    public function commandName(): string
    {
        return 'trainee.reset_trainee_password';
    }
}

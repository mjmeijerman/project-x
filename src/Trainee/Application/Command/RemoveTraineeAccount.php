<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application\Command;

use Vakproef\Shared\Domain\Account\AccountRemoval;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Id;

/**
 * One trainee account loses its access, or stops existing as a person.
 */
final readonly class RemoveTraineeAccount implements Command
{
    public function __construct(
        public Id $traineeId,
        public AccountRemoval $removal,
        public string $confirmedEmail,
        public \DateTimeImmutable $at,
    ) {}

    public function commandName(): string
    {
        return 'trainee.remove_trainee_account';
    }
}

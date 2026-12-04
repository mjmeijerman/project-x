<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application\Command;

use Vakproef\Shared\Domain\Command\Command;

/**
 * Taking a second factor away: an admin clearing a colleague's, or the account itself
 * spending its last recovery code.
 *
 * The actor is in the command because the one refusal this write owns is about the
 * actor: an admin may clear somebody else's factor and not their own. That check lives
 * here and not only in the controller, because a rule the write path does not own is a
 * rule the next caller does not have.
 */
final readonly class ClearTraineeTwoFactor implements Command
{
    public function __construct(
        public string $traineeId,
        public string $actorId,
        public string $reason,
        public \DateTimeImmutable $at,
    ) {}

    public function commandName(): string
    {
        return 'trainee.clear_two_factor';
    }
}

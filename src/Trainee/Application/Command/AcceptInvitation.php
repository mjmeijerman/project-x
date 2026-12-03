<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application\Command;

use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Trainee\Domain\InvitationToken;

/**
 * Dispatched by the listener on InvitationAcceptanceRequested, and by nothing else.
 *
 * It carries the plaintext password once, on its way to the hasher: nothing below this
 * line stores it, and the command is never queued.
 */
final readonly class AcceptInvitation implements Command
{
    public function __construct(
        public InvitationToken $token,
        public string $password,
        public \DateTimeImmutable $acceptedAt,
    ) {}

    public function commandName(): string
    {
        return 'trainee.accept_invitation';
    }
}

<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application\Command;

use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Trainee\Domain\Email;

/**
 * Dispatched by the listener on InvitationResendRequested, and by nothing else.
 */
final readonly class ResendInvitation implements Command
{
    public function __construct(
        public Email $email,
        public \DateTimeImmutable $requestedAt,
    ) {}

    public function commandName(): string
    {
        return 'trainee.resend_invitation';
    }
}

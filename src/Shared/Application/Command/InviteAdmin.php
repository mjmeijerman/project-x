<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Command;

use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Id;

/**
 * Dispatched by the listener on AdminInvitationRequested, and by nothing else.
 *
 * The id is reserved by the caller so a retried click cannot mint a second account,
 * exactly like the trainee invitation.
 */
final readonly class InviteAdmin implements Command
{
    public function __construct(
        public string $adminId,
        public string $name,
        public string $email,
        public \DateTimeImmutable $requestedAt,
    ) {}

    public function commandName(): string
    {
        return 'admin.invite_admin';
    }
}

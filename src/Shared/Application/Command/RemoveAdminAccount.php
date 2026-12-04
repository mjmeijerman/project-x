<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Command;

use Vakproef\Shared\Domain\Account\AccountRemoval;
use Vakproef\Shared\Domain\Command\Command;

/**
 * One admin account loses its access, or stops existing as a person.
 *
 * It carries who asked, because "not yourself" needs the actor, and the typed address,
 * because a delete that only a form confirmed is a delete a second caller skips.
 */
final readonly class RemoveAdminAccount implements Command
{
    public function __construct(
        public string $adminId,
        public string $requestedBy,
        public AccountRemoval $removal,
        public string $confirmedEmail,
        public \DateTimeImmutable $at,
    ) {}

    public function commandName(): string
    {
        return 'admin.remove_admin_account';
    }
}

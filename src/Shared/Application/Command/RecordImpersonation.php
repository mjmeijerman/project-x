<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Command;

use Vakproef\Shared\Domain\Command\Command;

/**
 * Dispatched by the listener on AdminImpersonationRequested, and by nothing else.
 */
final readonly class RecordImpersonation implements Command
{
    public function __construct(
        public string $adminId,
        public string $traineeId,
        public bool $stopping,
        public \DateTimeImmutable $at,
    ) {}

    public function commandName(): string
    {
        return 'admin.record_impersonation';
    }
}

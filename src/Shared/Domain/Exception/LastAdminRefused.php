<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Exception;

/**
 * The last active admin cannot be revoked or deleted: the instance would have no door.
 *
 * Counted inside the command's own transaction, with the rows locked, so two admins who
 * remove each other at the same moment cannot both succeed.
 */
final class LastAdminRefused extends \RuntimeException implements DomainRuleViolation
{
    public static function becauseThereIsNoOther(): self
    {
        return new self('This is the last active admin of this instance.');
    }

    public function errorCode(): string
    {
        return 'last_admin_refused';
    }
}

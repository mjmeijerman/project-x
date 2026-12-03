<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Exception;

/**
 * This address is already an admin of this instance.
 *
 * Inviting it again would be a second account behind the same login. The panel says
 * "Deze beheerder bestaat al" and mails nothing.
 */
final class AdminEmailAlreadyInUse extends \RuntimeException implements DomainRuleViolation
{
    public static function for(string $email): self
    {
        return new self(sprintf('%s is already an admin of this instance.', $email));
    }

    public function errorCode(): string
    {
        return 'admin_email_already_in_use';
    }
}

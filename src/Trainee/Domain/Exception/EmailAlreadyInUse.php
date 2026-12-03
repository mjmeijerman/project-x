<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Domain\Exception;

use Vakproef\Shared\Domain\Exception\DomainRuleViolation;
use Vakproef\Trainee\Domain\Email;

/**
 * The address already belongs to a trainee of this instance.
 *
 * Inviting it again would be a second account with the same login; the honest action
 * is "opnieuw uitnodigen" on the existing one, which reissues its token.
 */
final class EmailAlreadyInUse extends \RuntimeException implements DomainRuleViolation
{
    public static function for(Email $email): self
    {
        return new self(sprintf('%s is already a trainee of this instance.', $email->toString()));
    }

    public function errorCode(): string
    {
        return 'email_already_in_use';
    }
}

<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Domain\Exception;

use Vakproef\Shared\Domain\Exception\DomainRuleViolation;
use Vakproef\Trainee\Domain\Email;

final class InvitationExpired extends \RuntimeException implements DomainRuleViolation
{
    public static function for(Email $email): self
    {
        return new self(sprintf('The invitation for %s expired.', $email->toString()));
    }

    public function errorCode(): string
    {
        return 'invitation_expired';
    }
}

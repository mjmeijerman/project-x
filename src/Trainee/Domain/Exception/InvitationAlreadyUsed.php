<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Domain\Exception;

use Vakproef\Shared\Domain\Exception\DomainRuleViolation;
use Vakproef\Trainee\Domain\Email;

/**
 * The second click on a link that already produced an account.
 *
 * A token is single-use: accepting it twice would mean choosing a password twice and
 * overwriting the first one, which is a way to take over an account with a leaked mail.
 */
final class InvitationAlreadyUsed extends \RuntimeException implements DomainRuleViolation
{
    public static function for(Email $email): self
    {
        return new self(sprintf('The invitation for %s has already been used.', $email->toString()));
    }

    public function errorCode(): string
    {
        return 'invitation_already_used';
    }
}

<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Exception;

/**
 * A delete is confirmed by typing the account's address, and this is not it.
 *
 * The command refuses rather than trusting the panel to have compared the two strings:
 * a confirmation that only exists in a form is one a second caller skips.
 */
final class RemovalConfirmationMismatch extends \RuntimeException implements DomainRuleViolation
{
    public static function becauseTheAddressDoesNotMatch(): self
    {
        return new self('The confirmation does not match the address of this account.');
    }

    public function errorCode(): string
    {
        return 'removal_confirmation_mismatch';
    }
}

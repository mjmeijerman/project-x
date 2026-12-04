<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Exception;

/**
 * A step that needs an enrolled factor met an account that has none.
 *
 * Not a fault: it is the state every account is in before its first enrolment, and the
 * answer is the enrolment page rather than an error - unless the caller asked for
 * something that only an enrolled factor can do, which is what this names.
 */
final class TwoFactorNotEnrolled extends \RuntimeException
{
    public static function forAccount(string $accountId): self
    {
        return new self(sprintf('Account %s has not enrolled a second factor.', $accountId));
    }

    public function errorCode(): string
    {
        return 'two_factor_not_enrolled';
    }
}

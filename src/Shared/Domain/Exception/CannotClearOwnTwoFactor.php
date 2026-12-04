<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Exception;

/**
 * An admin pressed "clear this account's second factor" on their own row.
 *
 * Refused on purpose: the last path in must not be one you can cut. Somebody else in
 * the panel clears it, and the person who lost the phone asks a colleague.
 *
 * A violation, not a bare RuntimeException, so the panel answers it with the sentence in
 * errors.cannot_clear_own_two_factor instead of a stack trace.
 */
final class CannotClearOwnTwoFactor extends \RuntimeException implements DomainRuleViolation
{
    public static function create(): self
    {
        return new self('An admin may not clear their own second factor; ask another admin.');
    }

    public function errorCode(): string
    {
        return 'cannot_clear_own_two_factor';
    }
}

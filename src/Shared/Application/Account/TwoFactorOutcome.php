<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Account;

/**
 * The answer to "is this code the second factor", and the reason it is not.
 *
 * The reason never reaches the browser. It exists because the log is the only place
 * where "wrong code", "expired code", "replayed step" and "not enrolled" are allowed to
 * differ - an operator reading the log can tell a clock that drifts from an attacker,
 * a person staring at the form cannot tell anything from the response, which is the
 * whole point.
 */
final readonly class TwoFactorOutcome
{
    private function __construct(public bool $passed, public string $reason) {}

    public static function passed(): self
    {
        return new self(true, 'accepted');
    }

    /**
     * The recovery-code path: it passed, and it also ends the factor.
     */
    public static function passedWithRecoveryCode(): self
    {
        return new self(true, 'recovery_code_used');
    }

    public static function refused(string $reason): self
    {
        return new self(false, $reason);
    }
}

<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Account;

/**
 * The record of which TOTP step has been spent, so a code that is still inside its
 * thirty-second window cannot be typed twice.
 *
 * Not a column: the fact is only interesting for as long as the window plus the drift
 * lasts, and the cache already holds it with a TTL. Claiming a step is atomic - the
 * second claim of the same step loses - because two requests with the same code, one
 * millisecond apart, must not both open a door.
 */
interface TotpStepGuard
{
    public function claim(Audience $audience, string $accountId, int $step, \DateTimeImmutable $at): bool;
}

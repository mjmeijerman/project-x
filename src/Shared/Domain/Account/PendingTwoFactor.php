<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Account;

/**
 * Where a half-finished sign-in waits: the cache, keyed by account id, with a TTL.
 *
 * A port because the cache is a framework thing and the domain may not name it; the
 * implementation is one small class over the cache repository. Ending it is what a
 * completed sign-in, a refusal past the attempt limit and a cleared factor all do.
 */
interface PendingTwoFactor
{
    /** Inactivity, not a session length: a sign-in left alone for half an hour is gone. */
    public const LIFETIME_MINUTES = 30;

    /**
     * The attempt limit for a code typed at this step. Five, the same number the
     * mailed code uses per code, so one form cannot be a cheaper brute force than the
     * other: six digits is a million, and a million divided by five per session is
     * still not a way in.
     */
    public const MAX_ATTEMPTS = 5;

    public function start(Audience $audience, string $accountId, \DateTimeImmutable $at): PendingTwoFactorState;

    public function find(Audience $audience, string $accountId): ?PendingTwoFactorState;

    public function save(PendingTwoFactorState $state): void;

    public function end(Audience $audience, string $accountId): void;
}

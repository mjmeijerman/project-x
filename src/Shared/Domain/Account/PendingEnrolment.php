<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Account;

/**
 * The store of started enrolments, keyed by account, with a TTL.
 */
interface PendingEnrolment
{
    public const LIFETIME_MINUTES = 30;

    public function remember(Audience $audience, string $accountId, TwoFactorMethod $method, ?string $secret, \DateTimeImmutable $at): PendingEnrolmentState;

    public function find(Audience $audience, string $accountId): ?PendingEnrolmentState;

    public function forget(Audience $audience, string $accountId): void;
}

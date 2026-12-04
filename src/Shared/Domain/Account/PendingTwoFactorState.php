<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Account;

/**
 * A sign-in that passed the password and stopped before the door.
 *
 * It lives in the cache, never in the session: the session carries the account id and
 * nothing else, so a session that is stolen before the second step steals an id the
 * attacker cannot use without the factor. The 30 minutes are inactivity, not a fixed
 * window - every save slides it.
 */
final readonly class PendingTwoFactorState
{
    public function __construct(
        public Audience $audience,
        public string $accountId,
        public int $attempts,
        public \DateTimeImmutable $expiresAt,
        public bool $passed,
    ) {}

    public static function started(Audience $audience, string $accountId, \DateTimeImmutable $at): self
    {
        return new self($audience, $accountId, 0, self::slide($at), false);
    }

    public function withAttempt(\DateTimeImmutable $at): self
    {
        return new self($this->audience, $this->accountId, $this->attempts + 1, self::slide($at), $this->passed);
    }

    public function passed(\DateTimeImmutable $at): self
    {
        return new self($this->audience, $this->accountId, 0, self::slide($at), true);
    }

    public function failedAttempts(): int
    {
        return $this->attempts;
    }

    private static function slide(\DateTimeImmutable $at): \DateTimeImmutable
    {
        return $at->add(new \DateInterval('PT'.PendingTwoFactor::LIFETIME_MINUTES.'M'));
    }
}

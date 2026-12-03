<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Account;

/**
 * A token as the store knows it: for whom, for how long, and whether it was used.
 */
final readonly class IssuedToken
{
    public function __construct(
        public Audience $audience,
        public string $email,
        public \DateTimeImmutable $expiresAt,
        public bool $used,
    ) {}

    public function isUsableAt(\DateTimeImmutable $at): bool
    {
        return ! $this->used && $this->expiresAt > $at;
    }
}

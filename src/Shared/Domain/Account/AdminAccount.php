<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Account;

/**
 * An admin as the account layer knows it: a name, an address, and the door it opens.
 *
 * Not an aggregate: an admin has no rules that need a transaction of their own (the
 * panel's own guard is the rule), so the layer stores a row and the write path records
 * the fact. Appearance and translations work the same way in this layer.
 *
 * The two moments are carried because "does this account still open the panel" is asked
 * on the read path too: a password reset and a sign-in both have to answer no.
 */
final readonly class AdminAccount
{
    public function __construct(
        public string $id,
        public string $name,
        public string $email,
        public ?\DateTimeImmutable $revokedAt = null,
        public ?\DateTimeImmutable $deletedAt = null,
    ) {}

    public function maySignIn(): bool
    {
        return $this->revokedAt === null && $this->deletedAt === null;
    }
}

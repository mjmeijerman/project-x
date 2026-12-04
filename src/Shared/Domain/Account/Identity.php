<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Account;

/**
 * One person, as far as proving who they are goes: an address and a password hash.
 *
 * Deliberately not an aggregate: an identity has no rule that needs a transaction of its
 * own. "One address, one password, one second factor" is the unique index on the table,
 * and the tests that hold it are about the two doors, not about a model that could refuse
 * something. What it does carry is the distinction the sign-in path asks about:
 *
 * - a hash means this identity can sign in on any door it holds a role on;
 * - no hash means the person has not chosen one yet - an invitation nobody accepted, a
 *   panel account whose link is still in an inbox - and the only way in is that link.
 *
 * The second factor is next to it, in the same row, because a person with two roles has
 * one authenticator and one set of recovery codes; `TwoFactorAccounts` is the port that
 * reads and writes it, and it addresses the row by the role it is asked about.
 */
final readonly class Identity
{
    public function __construct(
        public string $id,
        public string $email,
        public ?string $passwordHash = null,
    ) {}

    public function hasPassword(): bool
    {
        return $this->passwordHash !== null && trim($this->passwordHash) !== '';
    }
}

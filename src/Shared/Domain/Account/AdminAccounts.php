<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Account;

/**
 * The admin store: the one place that reads and writes panel accounts.
 */
interface AdminAccounts
{
    public function byEmail(string $email): ?AdminAccount;

    public function byId(string $id): ?AdminAccount;

    /**
     * Creates the row with a password hash that opens nothing, and returns its id.
     *
     * "Invited" is not a status column: an account whose hash was generated from 40
     * random bytes and thrown away cannot sign in, and the link that sets a real
     * password is the only way in.
     */
    public function create(string $name, string $email, string $passwordHash): string;

    public function setPassword(string $id, string $passwordHash): void;
}

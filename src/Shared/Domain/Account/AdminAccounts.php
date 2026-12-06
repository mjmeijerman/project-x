<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Account;

/**
 * The admin store: the one place that reads and writes panel accounts.
 *
 * Two answers about the same row, and the difference matters: `byEmail()` and `byId()`
 * see every row that exists, tombstones included, because the unique index is what
 * decides whether an address is taken. `find()` restores the aggregate, which is where
 * "may this account still act" lives.
 */
interface AdminAccounts
{
    public function byEmail(string $email): ?AdminAccount;

    /**
     * The row with this key, or null - and null for anything that is not a key at all.
     *
     * The key is an auto-increment integer, and callers hand this method strings: the
     * panel reserves a UUID v4 for an invitation before a row exists. Comparing an integer
     * column with a string makes the database turn the string into a number ('1a3f…' is
     * 1), so an implementation that passes the string straight to a query answers with a
     * row nobody asked for. An id that cannot be a key is not somebody's row.
     */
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

    public function find(string $id): ?Admin;

    public function save(Admin $admin): void;

    /**
     * Removes the row outright: the account has nothing left that names it, so a
     * tombstone would be a monument to nobody.
     */
    public function forget(string $id): void;

    /**
     * How many admins other than this one still have access, counted with the rows
     * locked, inside the caller's transaction.
     *
     * Two admins pressing delete at the same moment both read the same number unless the
     * second one waits for the first to commit; the lock is what makes "the last admin"
     * a fact instead of a race.
     */
    public function activeCountExcept(string $id): int;

    /**
     * Whether any record outside the account's own lifecycle names it - an impersonation
     * somebody wrote down, for instance. That is what decides between a tombstone and a
     * deleted row.
     */
    public function hasForeignHistory(string $id): bool;
}

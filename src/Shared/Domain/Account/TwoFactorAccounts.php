<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Account;

/**
 * The store of second factors: one row per account, on the table the account lives on.
 *
 * Two doors, one port. The panel and the shell differ in where the row is and in what
 * sends a person there, not in what a second factor is, so the alternative - two
 * stores that drift apart on drift, on hashing and on what "cleared" means - is how
 * the shell ends up with a weaker factor than the panel.
 *
 * Nothing here decides anything: the aggregate is absent because a second factor has
 * no invariant beyond "confirmed or not", and the rules live in the command that owns
 * the transaction and in the query that reads a code.
 */
interface TwoFactorAccounts
{
    public function state(Audience $audience, string $accountId): ?TwoFactorState;

    /**
     * The address to mail a code to, or null when the account does not exist (any
     * more).
     */
    public function addressOf(Audience $audience, string $accountId): ?string;

    /**
     * Writes the factor in one UPDATE: method, secret, the moment it was confirmed and
     * the ten recovery-code hashes. A half-written factor is the state the sign-in
     * path cannot answer for, so there is one call and not four.
     *
     * @param  list<string>  $recoveryCodeHashes
     */
    public function enrol(
        Audience $audience,
        string $accountId,
        TwoFactorMethod $method,
        ?string $secret,
        \DateTimeImmutable $confirmedAt,
        array $recoveryCodeHashes,
    ): void;

    /**
     * Enrolled again, same method, one recovery code spent. The row keeps the factor.
     */
    public function spendRecoveryCode(Audience $audience, string $accountId, string $codeHash): void;

    /**
     * Back to "not enrolled": the next sign-in enrols again. Every column the factor
     * owns is emptied in the same update - a secret left behind by a switch is a way in
     * nobody wrote down.
     */
    public function clear(Audience $audience, string $accountId): void;
}

<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Account;

/**
 * The store of single-use account links: one row per link, addressed to one email,
 * for one door.
 *
 * A row is minted when a link is mailed and consumed when the password behind it is
 * set. Consuming is what makes it single-use; asking never changes anything, so a
 * re-loaded page cannot burn a link.
 */
interface AccountTokens
{
    public function issue(Audience $audience, string $email, AccountToken $token, \DateTimeImmutable $at): void;

    public function find(string $tokenHash): ?IssuedToken;

    public function consume(string $tokenHash, \DateTimeImmutable $at): void;

    /**
     * Ends every outstanding link for this address and door: a password that is set
     * today invalidates the link somebody else may still be holding.
     */
    public function revokeAllFor(Audience $audience, string $email, \DateTimeImmutable $at): void;
}

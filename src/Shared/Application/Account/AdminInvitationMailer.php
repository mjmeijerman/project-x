<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Account;

use Vakproef\Shared\Domain\Account\AccountToken;

/**
 * Port: the set-password mail for a new admin.
 *
 * It takes the token, so the secret lives in memory for exactly as long as it takes to
 * render one message. No password is ever part of a mail: the person chooses it.
 */
interface AdminInvitationMailer
{
    public function send(string $name, string $email, AccountToken $token, \DateTimeImmutable $expiresAt): void;
}

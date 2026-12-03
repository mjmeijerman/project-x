<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Account;

use Vakproef\Shared\Domain\Account\AccountToken;

/**
 * Port: the "here is a link to choose a new password" mail.
 *
 * One message for both doors, because the person on the other end does not care which
 * guard they end up on; the address decides that, silently (no account enumeration).
 */
interface PasswordResetMailer
{
    public function send(string $name, string $email, AccountToken $token, \DateTimeImmutable $expiresAt): void;
}

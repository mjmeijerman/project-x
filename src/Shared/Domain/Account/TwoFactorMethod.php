<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Account;

/**
 * The two second factors an account may choose, and there is no third.
 *
 * The choice belongs to the account holder, not to the instance: an administrator
 * cannot pick "app only" for somebody else, because a phone is a personal thing and a
 * mailbox is not the same door. Nothing here decides which is stronger - the sign-in
 * path treats both as "a code you have, that we did not send to the same place as the
 * password" and each carries its own limits.
 */
enum TwoFactorMethod: string
{
    case App = 'app';

    case Email = 'email';

    /**
     * The column is nullable and may carry anything a previous deploy wrote: an
     * unknown value is "not enrolled", never a fatal error on the sign-in path.
     */
    public static function fromStored(?string $value): ?self
    {
        return $value === null ? null : self::tryFrom($value);
    }

    public function sendsAMail(): bool
    {
        return $this === self::Email;
    }
}

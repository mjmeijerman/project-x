<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Account;

/**
 * The two verbs, and they are not degrees of the same one.
 *
 * Revoke takes the ability away and keeps everything the account ever did: the row stays,
 * the references stay, and the only way back is an explicit "restore access". Delete does
 * what revoke does and then removes the person: the address is freed, the name is gone,
 * and what pointed at the account keeps reading a placeholder.
 */
enum AccountRemoval: string
{
    case Revoke = 'revoke';
    case Delete = 'delete';

    public function deletes(): bool
    {
        return $this === self::Delete;
    }
}

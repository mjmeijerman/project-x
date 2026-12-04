<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Account;

/**
 * A port: end every session an account has open, right now.
 *
 * Revoking access is an aggregate decision, but the session that account is holding is
 * not in the aggregate - it lives in the framework's session store, which the domain may
 * not name. So the command that revokes asks this port, and the implementation behind it
 * knows what a session row looks like.
 */
interface SessionTerminator
{
    public function terminate(Audience $audience, string $accountId): void;
}

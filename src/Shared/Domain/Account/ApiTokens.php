<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Account;

/**
 * A port: take away every API token an account holds, right now.
 *
 * The sibling of SessionTerminator, and for the same reason. Revoking access is an
 * aggregate decision, but a token an integration is holding is not in the aggregate - it
 * lives in a table the framework reads - so the domain asks this question and an
 * implementation in Infrastructure knows what a token row looks like.
 *
 * A token is a session that does not need a browser: it outlives the request that created
 * it, so a revocation that ended only the browser sessions would leave the machine at the
 * other end of the API signed in for as long as the token lasts.
 */
interface ApiTokens
{
    public function revokeAllFor(Audience $audience, string $accountId): void;
}

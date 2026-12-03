<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Account;

/**
 * Port: one-way hashing, so the application layer never names a framework class.
 *
 * The trainee context has had its own since the first invitation; this is the same
 * boundary for the shared account path.
 */
interface AccountPasswordHasher
{
    public function make(string $plain): string;
}

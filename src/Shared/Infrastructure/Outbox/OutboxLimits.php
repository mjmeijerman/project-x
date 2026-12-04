<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Outbox;

/**
 * How patient this instance is with a failure that might go away on its own.
 *
 * Read from configuration on every pass rather than captured once, so a lambda that
 * changed `OUTBOX_MAX_ATTEMPTS` does not need a restart to be believed, and - the
 * reason this class exists - so the number is configuration and not a constant buried
 * in five relays that would drift apart.
 */
final readonly class OutboxLimits
{
    public function maxAttempts(): int
    {
        return max(1, (int) config('outbox.max_attempts'));
    }
}

<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Infrastructure\Jobs;

use Credentia\Enrollment\Infrastructure\Persistence\OutboxRelay;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * The async step of the write path: publishes what the outbox stored.
 *
 * Retries with exponential backoff, and a failure surfaces in Horizon as a failed
 * job with the outbox row still pending and its last_error filled in.
 */
final class RelayOutboxMessages implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;

    public int $timeout = 60;

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [1, 5, 30, 120];
    }

    public function handle(OutboxRelay $relay): int
    {
        return $relay->relay();
    }
}

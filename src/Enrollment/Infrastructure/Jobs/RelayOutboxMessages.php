<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Infrastructure\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Vakproef\Enrollment\Infrastructure\Persistence\OutboxRelay;

/**
 * The async step of the write path: publishes what the outbox stored.
 *
 * The job reports how many messages went out, and a row that could not be published is
 * the row's business: it keeps its attempt count and its reason, and the pass it was in
 * finished. A job that threw on the first refusal is what made a backlog behind one bad
 * row invisible, so nothing here fails the job on a listener's behalf.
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
        return $relay->relay()->dispatched;
    }
}

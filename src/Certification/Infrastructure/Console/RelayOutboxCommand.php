<?php

declare(strict_types=1);

namespace Vakproef\Certification\Infrastructure\Console;

use Illuminate\Console\Command;
use Vakproef\Certification\Infrastructure\Persistence\OutboxRelay;

final class RelayOutboxCommand extends Command
{
    protected $signature = 'certification:outbox:relay {--limit=100 : How many messages to publish in this run}';

    protected $description = 'Publish the pending outbox messages of the certification context';

    public function handle(OutboxRelay $relay): int
    {
        $report = $relay->relay((int) $this->option('limit'));

        // Both numbers, every pass: a run that published nothing because one listener
        // refused is not a run that did nothing, and the operator reading a log should
        // not have to open the outbox page to find that out.
        $this->info(sprintf('Published %d certification outbox message(s), %d failed this pass.', $report->dispatched, $report->failed));

        return self::SUCCESS;
    }
}

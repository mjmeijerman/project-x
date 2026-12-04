<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Infrastructure\Console;

use Illuminate\Console\Command;
use Vakproef\Catalog\Infrastructure\Persistence\OutboxRelay;

/**
 * The async step of the write path for this context: publishes what the catalog
 * outbox stored, which is how another context (Enrollment's projection) hears
 * about a published course.
 */
final class RelayOutboxCommand extends Command
{
    protected $signature = 'catalog:outbox:relay {--limit=100 : How many messages to publish in this run}';

    protected $description = 'Publish the pending outbox messages of the catalog context';

    public function handle(OutboxRelay $relay): int
    {
        $report = $relay->relay((int) $this->option('limit'));

        // Both numbers, every pass: a run that published nothing because one listener
        // refused is not a run that did nothing, and the operator reading a log should
        // not have to open the outbox page to find that out.
        $this->info(sprintf('Published %d catalog outbox message(s), %d failed this pass.', $report->dispatched, $report->failed));

        return self::SUCCESS;
    }
}

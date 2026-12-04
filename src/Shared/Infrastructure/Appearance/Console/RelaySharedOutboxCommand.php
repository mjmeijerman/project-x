<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Appearance\Console;

use Illuminate\Console\Command;
use Vakproef\Shared\Infrastructure\Appearance\SharedOutboxRelay;

/**
 * The async step of the write path for the shared layer.
 */
final class RelaySharedOutboxCommand extends Command
{
    protected $signature = 'vakproef:outbox:relay {--limit=100 : How many messages to publish in this run}';

    protected $description = 'Publish the pending outbox messages of the shared layer';

    public function handle(SharedOutboxRelay $relay): int
    {
        $report = $relay->relay((int) $this->option('limit'));

        // Both numbers, every pass: a run that published nothing because one listener
        // refused is not a run that did nothing, and the operator reading a log should
        // not have to open the outbox page to find that out.
        $this->info(sprintf('Published %d shared outbox message(s), %d failed this pass.', $report->dispatched, $report->failed));

        return self::SUCCESS;
    }
}

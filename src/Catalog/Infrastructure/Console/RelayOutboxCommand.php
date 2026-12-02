<?php

declare(strict_types=1);

namespace Credentia\Catalog\Infrastructure\Console;

use Credentia\Catalog\Infrastructure\Persistence\OutboxRelay;
use Illuminate\Console\Command;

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
        $published = $relay->relay((int) $this->option('limit'));

        $this->info(sprintf('Published %d catalog outbox message(s).', $published));

        return self::SUCCESS;
    }
}

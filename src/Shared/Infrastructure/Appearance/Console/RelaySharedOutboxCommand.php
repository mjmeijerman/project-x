<?php

declare(strict_types=1);

namespace Credentia\Shared\Infrastructure\Appearance\Console;

use Credentia\Shared\Infrastructure\Appearance\SharedOutboxRelay;
use Illuminate\Console\Command;

/**
 * The async step of the write path for the shared layer.
 */
final class RelaySharedOutboxCommand extends Command
{
    protected $signature = 'credentia:outbox:relay {--limit=100 : How many messages to publish in this run}';

    protected $description = 'Publish the pending outbox messages of the shared layer';

    public function handle(SharedOutboxRelay $relay): int
    {
        $published = $relay->relay((int) $this->option('limit'));

        $this->info(sprintf('Published %d shared outbox message(s).', $published));

        return self::SUCCESS;
    }
}

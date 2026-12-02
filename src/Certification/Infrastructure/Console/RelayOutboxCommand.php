<?php

declare(strict_types=1);

namespace Credentia\Certification\Infrastructure\Console;

use Credentia\Certification\Infrastructure\Persistence\OutboxRelay;
use Illuminate\Console\Command;

final class RelayOutboxCommand extends Command
{
    protected $signature = 'certification:outbox:relay {--limit=100 : How many messages to publish in this run}';

    protected $description = 'Publish the pending outbox messages of the certification context';

    public function handle(OutboxRelay $relay): int
    {
        $published = $relay->relay((int) $this->option('limit'));

        $this->info(sprintf('Published %d certification outbox message(s).', $published));

        return self::SUCCESS;
    }
}

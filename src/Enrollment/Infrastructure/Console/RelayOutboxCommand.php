<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Infrastructure\Console;

use Credentia\Enrollment\Infrastructure\Persistence\OutboxRelay;
use Illuminate\Console\Command;

final class RelayOutboxCommand extends Command
{
    protected $signature = 'outbox:relay {--limit=100 : How many messages to publish in this run}';

    protected $description = 'Publish the pending outbox messages of the enrollment context';

    public function handle(OutboxRelay $relay): int
    {
        $published = $relay->relay((int) $this->option('limit'));

        $this->info(sprintf('Published %d outbox message(s).', $published));

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Infrastructure\Console;

use Illuminate\Console\Command;
use Vakproef\Trainee\Infrastructure\Persistence\OutboxRelay;

final class RelayOutboxCommand extends Command
{
    protected $signature = 'trainee:outbox:relay {--limit=100 : How many messages to publish in this run}';

    protected $description = 'Publish the pending outbox messages of the trainee context';

    public function handle(OutboxRelay $relay): int
    {
        $this->info(sprintf('Published %d outbox message(s).', $relay->relay((int) $this->option('limit'))));

        return self::SUCCESS;
    }
}

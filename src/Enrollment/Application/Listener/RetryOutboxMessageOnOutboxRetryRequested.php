<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Listener;

use Vakproef\Enrollment\Application\Command\RetryOutboxMessage;
use Vakproef\Enrollment\Domain\Event\OutboxRetryRequested;
use Vakproef\Shared\Application\CommandBus;

final readonly class RetryOutboxMessageOnOutboxRetryRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(OutboxRetryRequested $event): void
    {
        $this->commands->dispatch(new RetryOutboxMessage($event->messageEventId()));
    }
}

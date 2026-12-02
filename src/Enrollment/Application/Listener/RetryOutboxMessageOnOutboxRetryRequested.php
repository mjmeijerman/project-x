<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Application\Listener;

use Credentia\Enrollment\Application\Command\RetryOutboxMessage;
use Credentia\Enrollment\Domain\Event\OutboxRetryRequested;
use Credentia\Shared\Application\CommandBus;

final readonly class RetryOutboxMessageOnOutboxRetryRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(OutboxRetryRequested $event): void
    {
        $this->commands->dispatch(new RetryOutboxMessage($event->messageEventId()));
    }
}

<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Command;

use Vakproef\Enrollment\Infrastructure\Persistence\OutboxRelay;
use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Domain\Command\Command;

/**
 * Publishes one message again, in its own step: a failing retry rolls back only the
 * retry, never the fact that produced the message.
 */
final readonly class RetryOutboxMessageHandler implements CommandHandler
{
    public function __construct(private OutboxRelay $relay) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof RetryOutboxMessage) {
            throw UnexpectedCommand::for(RetryOutboxMessage::class, $command::class);
        }

        $this->relay->retry($command->messageEventId);
    }
}

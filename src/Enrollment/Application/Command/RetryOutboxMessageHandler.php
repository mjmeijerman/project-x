<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Application\Command;

use Credentia\Enrollment\Infrastructure\Persistence\OutboxRelay;
use Credentia\Shared\Application\CommandHandler;
use Credentia\Shared\Application\Exception\UnexpectedCommand;
use Credentia\Shared\Domain\Command\Command;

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

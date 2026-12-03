<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Command;

use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Event\AdminImpersonationStarted;
use Vakproef\Shared\Domain\Event\AdminImpersonationStopped;
use Vakproef\Shared\Domain\Id;

/**
 * Writes the fact that a session was borrowed, in a transaction of its own.
 *
 * It touches no aggregate on purpose: what changed is a session, and the row that says
 * so is the whole record.
 */
final readonly class RecordImpersonationHandler implements CommandHandler
{
    public function __construct(
        private Outbox $outbox,
        private TransactionManager $transactions,
        private EventDispatcher $events,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof RecordImpersonation) {
            throw UnexpectedCommand::for(RecordImpersonation::class, $command::class);
        }

        /** @var AdminImpersonationStarted|AdminImpersonationStopped $event */
        $event = $this->transactions->transactional(function () use ($command): AdminImpersonationStarted|AdminImpersonationStopped {
            $event = $command->stopping
                ? new AdminImpersonationStopped(Id::generate(), $command->at, $command->adminId, $command->traineeId)
                : new AdminImpersonationStarted(Id::generate(), $command->at, $command->adminId, $command->traineeId);

            $this->outbox->record($event);

            return $event;
        });

        $this->events->dispatch($event);
    }
}

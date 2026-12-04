<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application\Listener;

use Vakproef\Shared\Application\CommandBus;
use Vakproef\Trainee\Application\Command\RemoveTraineeAccount;
use Vakproef\Trainee\Domain\Event\TraineeRemovalRequested;

/**
 * The translation layer: an intent in, one command out.
 */
final readonly class RemoveTraineeAccountOnTraineeRemovalRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(TraineeRemovalRequested $event): void
    {
        $this->commands->dispatch(new RemoveTraineeAccount(
            $event->traineeId(),
            $event->removal(),
            $event->confirmedEmail(),
            $event->occurredAt(),
        ));
    }
}

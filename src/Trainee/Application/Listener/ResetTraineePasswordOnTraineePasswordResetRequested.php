<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application\Listener;

use Vakproef\Shared\Application\CommandBus;
use Vakproef\Trainee\Application\Command\ResetTraineePassword;
use Vakproef\Trainee\Domain\Event\TraineePasswordResetRequested;

/**
 * The translation layer: an intent in, one command out.
 */
final readonly class ResetTraineePasswordOnTraineePasswordResetRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(TraineePasswordResetRequested $event): void
    {
        $this->commands->dispatch(new ResetTraineePassword(
            $event->traineeId(),
            $event->passwordHash(),
            $event->occurredAt(),
        ));
    }
}

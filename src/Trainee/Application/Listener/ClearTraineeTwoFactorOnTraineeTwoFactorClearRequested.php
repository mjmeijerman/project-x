<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application\Listener;

use Vakproef\Shared\Application\CommandBus;
use Vakproef\Trainee\Application\Command\ClearTraineeTwoFactor;
use Vakproef\Trainee\Domain\Event\TraineeTwoFactorClearRequested;

/**
 * The translation layer: an intent in, one command out.
 */
final readonly class ClearTraineeTwoFactorOnTraineeTwoFactorClearRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(TraineeTwoFactorClearRequested $event): void
    {
        $this->commands->dispatch(new ClearTraineeTwoFactor(
            $event->traineeId(),
            $event->actorId(),
            $event->reason(),
            $event->occurredAt(),
        ));
    }
}

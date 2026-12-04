<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application\Listener;

use Vakproef\Shared\Application\CommandBus;
use Vakproef\Trainee\Application\Command\ChangeTraineeTwoFactorMethod;
use Vakproef\Trainee\Domain\Event\TraineeTwoFactorMethodChangeRequested;

/**
 * The translation layer: an intent in, one command out.
 */
final readonly class ChangeTraineeTwoFactorMethodOnTraineeTwoFactorMethodChangeRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(TraineeTwoFactorMethodChangeRequested $event): void
    {
        $this->commands->dispatch(new ChangeTraineeTwoFactorMethod(
            $event->traineeId(),
            $event->method(),
            $event->secret(),
            $event->confirmedAt(),
            $event->recoveryCodeHashes(),
            $event->occurredAt(),
        ));
    }
}

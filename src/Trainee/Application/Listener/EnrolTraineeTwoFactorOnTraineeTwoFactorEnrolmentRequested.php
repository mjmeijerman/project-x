<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application\Listener;

use Vakproef\Shared\Application\CommandBus;
use Vakproef\Trainee\Application\Command\EnrolTraineeTwoFactor;
use Vakproef\Trainee\Domain\Event\TraineeTwoFactorEnrolmentRequested;

/**
 * The translation layer: an intent in, one command out.
 */
final readonly class EnrolTraineeTwoFactorOnTraineeTwoFactorEnrolmentRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(TraineeTwoFactorEnrolmentRequested $event): void
    {
        $this->commands->dispatch(new EnrolTraineeTwoFactor(
            $event->traineeId(),
            $event->method(),
            $event->secret(),
            $event->confirmedAt(),
            $event->recoveryCodeHashes(),
            $event->occurredAt(),
        ));
    }
}

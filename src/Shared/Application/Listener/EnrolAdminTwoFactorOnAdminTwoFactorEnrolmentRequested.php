<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Listener;

use Vakproef\Shared\Application\Command\EnrolAdminTwoFactor;
use Vakproef\Shared\Application\CommandBus;
use Vakproef\Shared\Domain\Event\AdminTwoFactorEnrolmentRequested;

/**
 * The translation layer: an intent in, one command out.
 */
final readonly class EnrolAdminTwoFactorOnAdminTwoFactorEnrolmentRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(AdminTwoFactorEnrolmentRequested $event): void
    {
        $this->commands->dispatch(new EnrolAdminTwoFactor(
            $event->adminId(),
            $event->method(),
            $event->secret(),
            $event->confirmedAt(),
            $event->recoveryCodeHashes(),
            $event->occurredAt(),
        ));
    }
}

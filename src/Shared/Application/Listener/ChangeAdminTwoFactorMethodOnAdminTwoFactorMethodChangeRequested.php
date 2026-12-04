<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Listener;

use Vakproef\Shared\Application\Command\ChangeAdminTwoFactorMethod;
use Vakproef\Shared\Application\CommandBus;
use Vakproef\Shared\Domain\Event\AdminTwoFactorMethodChangeRequested;

/**
 * The translation layer: an intent in, one command out.
 */
final readonly class ChangeAdminTwoFactorMethodOnAdminTwoFactorMethodChangeRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(AdminTwoFactorMethodChangeRequested $event): void
    {
        $this->commands->dispatch(new ChangeAdminTwoFactorMethod(
            $event->adminId(),
            $event->method(),
            $event->secret(),
            $event->confirmedAt(),
            $event->recoveryCodeHashes(),
            $event->occurredAt(),
        ));
    }
}

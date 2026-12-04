<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Listener;

use Vakproef\Shared\Application\Command\ClearAdminTwoFactor;
use Vakproef\Shared\Application\CommandBus;
use Vakproef\Shared\Domain\Event\AdminTwoFactorClearRequested;

/**
 * The translation layer: an intent in, one command out.
 */
final readonly class ClearAdminTwoFactorOnAdminTwoFactorClearRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(AdminTwoFactorClearRequested $event): void
    {
        $this->commands->dispatch(new ClearAdminTwoFactor(
            $event->adminId(),
            $event->actorId(),
            $event->reason(),
            $event->occurredAt(),
        ));
    }
}

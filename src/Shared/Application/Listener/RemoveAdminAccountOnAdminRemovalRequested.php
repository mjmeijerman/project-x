<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Listener;

use Vakproef\Shared\Application\Command\RemoveAdminAccount;
use Vakproef\Shared\Application\CommandBus;
use Vakproef\Shared\Domain\Event\AdminRemovalRequested;

/**
 * The translation layer: an intent in, one command out.
 */
final readonly class RemoveAdminAccountOnAdminRemovalRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(AdminRemovalRequested $event): void
    {
        $this->commands->dispatch(new RemoveAdminAccount(
            $event->adminId(),
            $event->requestedBy(),
            $event->removal(),
            $event->confirmedEmail(),
            $event->occurredAt(),
        ));
    }
}

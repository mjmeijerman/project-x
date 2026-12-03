<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Listener;

use Vakproef\Shared\Application\Command\RecordImpersonation;
use Vakproef\Shared\Application\CommandBus;
use Vakproef\Shared\Domain\Event\AdminImpersonationRequested;

/**
 * The translation layer: an intent in, one command out.
 */
final readonly class RecordImpersonationOnAdminImpersonationRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(AdminImpersonationRequested $event): void
    {
        $this->commands->dispatch(new RecordImpersonation(
            $event->adminId(),
            $event->traineeId(),
            $event->isStopping(),
            $event->occurredAt(),
        ));
    }
}

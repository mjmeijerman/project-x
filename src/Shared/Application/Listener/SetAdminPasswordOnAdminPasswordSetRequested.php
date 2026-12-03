<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Listener;

use Vakproef\Shared\Application\Command\SetAdminPassword;
use Vakproef\Shared\Application\CommandBus;
use Vakproef\Shared\Domain\Event\AdminPasswordSetRequested;

/**
 * The translation layer: an intent in, one command out.
 */
final readonly class SetAdminPasswordOnAdminPasswordSetRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(AdminPasswordSetRequested $event): void
    {
        $this->commands->dispatch(new SetAdminPassword(
            $event->adminId(),
            $event->passwordHash(),
            $event->occurredAt(),
        ));
    }
}

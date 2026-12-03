<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Listener;

use Vakproef\Shared\Application\Command\InviteAdmin;
use Vakproef\Shared\Application\CommandBus;
use Vakproef\Shared\Domain\Event\AdminInvitationRequested;

/**
 * The translation layer: an intent in, one command out.
 */
final readonly class InviteAdminOnAdminInvitationRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(AdminInvitationRequested $event): void
    {
        $this->commands->dispatch(new InviteAdmin(
            $event->adminId(),
            $event->name(),
            $event->email(),
            $event->occurredAt(),
        ));
    }
}

<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application\Listener;

use Vakproef\Shared\Application\CommandBus;
use Vakproef\Trainee\Application\Command\AcceptInvitation;
use Vakproef\Trainee\Domain\Event\InvitationAcceptanceRequested;

final readonly class AcceptInvitationOnInvitationAcceptanceRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(InvitationAcceptanceRequested $event): void
    {
        $this->commands->dispatch(new AcceptInvitation(
            $event->token(),
            $event->password(),
            $event->occurredAt(),
        ));
    }
}

<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application\Listener;

use Vakproef\Shared\Application\CommandBus;
use Vakproef\Trainee\Application\Command\ResendInvitation;
use Vakproef\Trainee\Domain\Email;
use Vakproef\Trainee\Domain\Event\InvitationResendRequested;

final readonly class ResendInvitationOnInvitationResendRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(InvitationResendRequested $event): void
    {
        $this->commands->dispatch(new ResendInvitation(
            Email::fromString($event->email()),
            $event->occurredAt(),
        ));
    }
}

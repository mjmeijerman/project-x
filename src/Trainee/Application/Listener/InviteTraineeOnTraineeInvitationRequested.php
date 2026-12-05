<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Application\Listener;

use Vakproef\Shared\Application\CommandBus;
use Vakproef\Trainee\Application\Command\InviteTrainee;
use Vakproef\Trainee\Domain\Email;
use Vakproef\Trainee\Domain\Event\TraineeInvitationRequested;

/**
 * The translation layer: an intent in, one command out.
 */
final readonly class InviteTraineeOnTraineeInvitationRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(TraineeInvitationRequested $event): void
    {
        $this->commands->dispatch(new InviteTrainee(
            $event->traineeId(),
            $event->name(),
            Email::fromString($event->email()),
            $event->courseId(),
            $event->enrollmentId(),
            $event->occurredAt(),
            $event->courseTitle(),
        ));
    }
}

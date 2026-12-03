<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Listener;

use Vakproef\Enrollment\Application\Command\RecordQuizAttempt;
use Vakproef\Enrollment\Domain\Event\QuizAttemptRequested;
use Vakproef\Shared\Application\CommandBus;

final readonly class RecordQuizAttemptOnQuizAttemptRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(QuizAttemptRequested $event): void
    {
        $this->commands->dispatch(new RecordQuizAttempt(
            $event->enrollmentId(),
            $event->ownerType(),
            $event->ownerId(),
            $event->answers(),
        ));
    }
}

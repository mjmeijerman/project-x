<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Application\Listener;

use Credentia\Enrollment\Application\Command\CompleteLesson;
use Credentia\Enrollment\Domain\Event\LessonCompletionRequested;
use Credentia\Shared\Application\CommandBus;

final readonly class CompleteLessonOnLessonCompletionRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(LessonCompletionRequested $event): void
    {
        $this->commands->dispatch(new CompleteLesson(
            $event->enrollmentId(),
            $event->lessonId(),
        ));
    }
}

<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Listener;

use Vakproef\Enrollment\Application\Command\CompleteLesson;
use Vakproef\Enrollment\Domain\Event\LessonCompletionRequested;
use Vakproef\Shared\Application\CommandBus;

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

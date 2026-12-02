<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Application\Listener;

use Vakproef\Catalog\Application\Command\AddLesson;
use Vakproef\Catalog\Domain\Event\LessonAdditionRequested;
use Vakproef\Shared\Application\CommandBus;

final readonly class AddLessonOnLessonAdditionRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(LessonAdditionRequested $event): void
    {
        $this->commands->dispatch(new AddLesson(
            $event->courseId(),
            $event->lessonId(),
            $event->title(),
        ));
    }
}

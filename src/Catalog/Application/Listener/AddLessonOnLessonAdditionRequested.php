<?php

declare(strict_types=1);

namespace Credentia\Catalog\Application\Listener;

use Credentia\Catalog\Application\Command\AddLesson;
use Credentia\Catalog\Domain\Event\LessonAdditionRequested;
use Credentia\Shared\Application\CommandBus;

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

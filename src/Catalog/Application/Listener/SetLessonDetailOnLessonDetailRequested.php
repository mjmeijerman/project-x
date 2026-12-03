<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Application\Listener;

use Vakproef\Catalog\Application\Command\SetLessonDetail;
use Vakproef\Catalog\Domain\Event\LessonDetailRequested;
use Vakproef\Shared\Application\CommandBus;

final readonly class SetLessonDetailOnLessonDetailRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(LessonDetailRequested $event): void
    {
        $this->commands->dispatch(new SetLessonDetail(
            $event->courseId(),
            $event->lessonId(),
            $event->minutes(),
        ));
    }
}

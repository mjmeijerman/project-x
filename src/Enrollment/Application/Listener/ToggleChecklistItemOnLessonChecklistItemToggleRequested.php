<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Listener;

use Vakproef\Enrollment\Application\Command\ToggleChecklistItem;
use Vakproef\Enrollment\Domain\Checklist\ChecklistItemKey;
use Vakproef\Enrollment\Domain\Event\LessonChecklistItemToggleRequested;
use Vakproef\Shared\Application\CommandBus;

/**
 * The one step between the intent and the aggregate: the request names a lesson and an
 * item, the command names the same two plus the state the learner asked for.
 */
final readonly class ToggleChecklistItemOnLessonChecklistItemToggleRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(LessonChecklistItemToggleRequested $event): void
    {
        $this->commands->dispatch(new ToggleChecklistItem(
            $event->enrollmentId(),
            $event->lessonId(),
            ChecklistItemKey::fromString($event->itemKey()),
            $event->checked(),
        ));
    }
}

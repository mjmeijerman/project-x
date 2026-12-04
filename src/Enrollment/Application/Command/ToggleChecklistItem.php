<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Command;

use Vakproef\Enrollment\Domain\Checklist\ChecklistItemKey;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Id;

/**
 * Dispatched by the listener on LessonChecklistItemToggleRequested, and by nothing else.
 */
final readonly class ToggleChecklistItem implements Command
{
    public function __construct(
        public Id $enrollmentId,
        public Id $lessonId,
        public ChecklistItemKey $itemKey,
        public bool $checked,
    ) {}

    public function commandName(): string
    {
        return 'enrollment.toggle_checklist_item';
    }
}

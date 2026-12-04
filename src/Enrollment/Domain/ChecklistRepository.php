<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain;

use Vakproef\Enrollment\Domain\Checklist\LessonChecklist;
use Vakproef\Shared\Domain\Id;

/**
 * Stores and restores one learner's ticks on one lesson's checklist, next to the
 * aggregate that owns them.
 *
 * `get` answers a fresh checklist when nothing is stored: a lesson nobody has ticked is
 * not a missing row, it is a checklist with no answers yet.
 */
interface ChecklistRepository
{
    public function get(Id $enrollmentId, Id $lessonId): LessonChecklist;

    public function save(LessonChecklist $checklist): void;
}

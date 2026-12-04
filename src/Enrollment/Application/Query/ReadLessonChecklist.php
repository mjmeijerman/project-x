<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Query;

use Vakproef\Shared\Domain\Id;

/**
 * Port: the checklist a learner sees on one lesson, with their own ticks in it.
 */
interface ReadLessonChecklist
{
    /**
     * @param  string  $lessonId  the lesson whose body is being read
     * @param  string  $body  the body in the reader's language, task items included
     */
    public function for(Id $enrollmentId, string $lessonId, string $body): LessonChecklistView;
}

<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Query;

use Vakproef\Shared\Domain\Id;

/**
 * Port: the readable content of one course, in one language.
 *
 * The English value falls back to the Dutch one only where a value is genuinely missing -
 * which cannot happen for a published course, because publishing refuses an incomplete
 * translation, and can happen for a course that is still a draft.
 */
interface ReadCourseMaterial
{
    /**
     * @param  string  $curriculumTitle  the course title the curriculum carries, used when no text has arrived yet
     * @param  array<string, string>  $curriculum  lesson id => the title the curriculum gave it, in order
     */
    public function course(Id $courseId, string $curriculumTitle, array $curriculum, string $locale): CourseMaterial;
}

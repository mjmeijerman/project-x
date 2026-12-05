<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application;

use Vakproef\Shared\Domain\Id;

/**
 * Port: the curriculum of a published course, as Catalog last told us.
 *
 * Enrollment reads a projection, never Catalog itself: the answer comes from a row
 * this context owns, filled by Catalog's fact events. A published course that never
 * reached the projection is indistinguishable from one that does not exist, which is
 * exactly the answer an enrollment needs (refuse, do not guess).
 */
interface CourseCurriculum
{
    public function publishedCourse(Id $courseId): ?PublishedCurriculum;

    /**
     * Whether Catalog has ever mentioned this course.
     *
     * The difference between "there is no such course" (404) and "there is one and it is
     * not enrollable yet" (409): the projection keeps a row for a draft and for an archived
     * course, so a miss is an identifier nobody ever issued (PW-09).
     */
    public function knows(Id $courseId): bool;
}

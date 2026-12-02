<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Application;

use Credentia\Shared\Domain\Id;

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
}

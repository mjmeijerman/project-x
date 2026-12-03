<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Application\Query;

/**
 * The courses this instance currently offers: published, newest first.
 *
 * A read, called straight from the controller - there is no event on this path.
 * Archived and draft courses are absent, because "what we offer" and "what we are
 * still writing" are different questions and the front door answers the first.
 */
interface PublishedCourses
{
    /**
     * @return list<PublishedCourseSummary>
     */
    public function all(): array;
}

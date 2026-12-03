<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Infrastructure\Persistence;

use Vakproef\Catalog\Application\Query\PublishedCourses;
use Vakproef\Catalog\Application\Query\PublishedCourseSummary;
use Vakproef\Catalog\Domain\CourseStatus;
use Vakproef\Shared\Domain\Id;

/**
 * One indexed read of the catalog's own table, inside the catalog's own schema.
 *
 * The title comes from the row, not from the translation table: an instance ships one
 * language per course title today, and a title lookup that joined the content tables
 * would be a second definition of "the title of this course".
 */
final readonly class EloquentPublishedCourses implements PublishedCourses
{
    /**
     * @return list<PublishedCourseSummary>
     */
    public function all(): array
    {
        $rows = CourseRecord::query()
            ->where('status', CourseStatus::Published->value)
            ->orderByDesc('published_at')
            ->orderBy('title')
            ->get(['id', 'title']);

        $courses = [];

        foreach ($rows as $row) {
            $courses[] = new PublishedCourseSummary(Id::fromString((string) $row->id), (string) $row->title);
        }

        return $courses;
    }
}

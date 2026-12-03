<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Application\Query;

use Vakproef\Shared\Domain\Id;

/**
 * What the front door shows about a course: a title and a way in.
 *
 * Not a CourseView: a visitor who is not signed in has no business reading the
 * curriculum, and a query that answers more than the page renders is a query that
 * leaks the day somebody renders it.
 */
final readonly class PublishedCourseSummary
{
    public function __construct(public Id $id, public string $title) {}
}

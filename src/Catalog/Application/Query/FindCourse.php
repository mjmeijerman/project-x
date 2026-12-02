<?php

declare(strict_types=1);

namespace Credentia\Catalog\Application\Query;

use Credentia\Shared\Domain\Id;

/**
 * Reads are queries: a controller calls this directly, with no event in between.
 */
interface FindCourse
{
    public function find(Id $courseId): ?CourseView;
}

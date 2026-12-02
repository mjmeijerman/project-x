<?php

declare(strict_types=1);

namespace Credentia\Catalog\Domain;

use Credentia\Shared\Domain\Id;

/**
 * Stores and restores the course aggregate, next to the aggregate it stores.
 */
interface CourseRepository
{
    public function get(Id $courseId): ?Course;

    public function save(Course $course): void;
}

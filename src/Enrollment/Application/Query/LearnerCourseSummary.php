<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Query;

/**
 * One line of "my courses": the title, where the learner is, and nothing about anyone
 * else on the course.
 */
final readonly class LearnerCourseSummary
{
    public function __construct(
        public string $courseId,
        public string $title,
        public string $status,
        public int $lessonCount,
        public int $completedCount,
    ) {}
}

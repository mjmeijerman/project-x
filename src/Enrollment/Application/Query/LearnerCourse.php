<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Query;

/**
 * One course as its own learner sees it: the lessons in order, with what is done.
 *
 * The enrollment id is deliberately absent. A page identifies a course by the course,
 * never by an enrollment: an id in a url is a thing to tamper with, and the server can
 * look up which enrollment this learner holds.
 */
final readonly class LearnerCourse
{
    /**
     * @param  list<LearnerLesson>  $lessons
     */
    public function __construct(
        public string $courseId,
        public string $title,
        public string $status,
        public array $lessons,
        public int $completedCount,
    ) {}

    public function lessonCount(): int
    {
        return count($this->lessons);
    }

    public function isCompleted(): bool
    {
        return $this->lessons !== [] && $this->completedCount === count($this->lessons);
    }
}

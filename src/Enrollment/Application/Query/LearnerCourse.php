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

    /**
     * The lesson at a curriculum position, or null when the course is not that long.
     *
     * A url names a position - /les/3 - and the scheme of the course is the curriculum's,
     * so this is the lookup the page does. It answers what the position holds, never
     * whether that lesson may be opened: `open` on the answer is the rule's verdict.
     */
    public function lessonAt(int $position): ?LearnerLesson
    {
        foreach ($this->lessons as $lesson) {
            if ($lesson->position === $position) {
                return $lesson;
            }
        }

        return null;
    }

    /** Where a lesson sits in the course, or null when the course does not contain it. */
    public function positionOf(string $lessonId): ?int
    {
        return $this->lessonById($lessonId)?->position;
    }

    public function lessonById(string $lessonId): ?LearnerLesson
    {
        foreach ($this->lessons as $lesson) {
            if ($lesson->lessonId === $lessonId) {
                return $lesson;
            }
        }

        return null;
    }

    /**
     * The lesson somebody is on: the first that is open and not done.
     *
     * There is at most one, because the order rule opens exactly one uncompleted lesson,
     * and it is null only when every lesson is done. "Where do I continue" is the
     * question the course page answers with this, and it never counts indices itself.
     */
    public function currentLesson(): ?LearnerLesson
    {
        foreach ($this->lessons as $lesson) {
            if ($lesson->isCurrent()) {
                return $lesson;
            }
        }

        return null;
    }
}

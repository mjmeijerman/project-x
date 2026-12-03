<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Query;

/**
 * One lesson of one course, as its learner sees it: its name, its place, and what the
 * course's order rule says about it.
 *
 * `open` and `waitingFor` come from `Vakproef\Enrollment\Domain\LessonSequence`, the same
 * rule the aggregate refuses a write with. A view formats these; it does not compare an
 * index to work out that a lesson is closed.
 */
final readonly class LearnerLesson
{
    public function __construct(
        public string $lessonId,
        public string $title,
        public int $position,
        public bool $completed,
        public bool $open,
        public ?string $waitingFor,
        public ?int $waitingForPosition,
        public ?string $waitingForLessonId,
    ) {}

    /** The lesson somebody is on: open, not done, and the first of its kind. */
    public function isCurrent(): bool
    {
        return $this->open && ! $this->completed;
    }

    public function isLocked(): bool
    {
        return ! $this->open;
    }
}

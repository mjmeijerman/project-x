<?php

declare(strict_types=1);

namespace Credentia\Catalog\Domain;

use Credentia\Catalog\Domain\Exception\InvalidCurriculum;
use Credentia\Catalog\Domain\Exception\InvalidPrerequisite;
use Credentia\Catalog\Domain\Exception\LessonAlreadyInCourse;
use Credentia\Catalog\Domain\Exception\LessonNotInCourse;
use Credentia\Catalog\Domain\Exception\PrerequisiteWouldBreak;
use Credentia\Shared\Domain\Id;

/**
 * The ordered lessons of a course and the rules between them.
 *
 * Everything that could make a curriculum unreadable is refused here, at the door:
 * positions are unique and contiguous from 1, lesson ids are unique, and every
 * prerequisite names lessons that are actually in the course. A consumer can
 * therefore trust a curriculum without re-checking it.
 */
final readonly class Curriculum
{
    /**
     * @param  list<Lesson>  $lessons
     * @param  list<Prerequisite>  $prerequisites
     */
    private function __construct(
        private array $lessons,
        private array $prerequisites,
    ) {
        $expected = 1;

        foreach ($lessons as $lesson) {
            if ($lesson->position() !== $expected) {
                throw InvalidCurriculum::because(sprintf('Lesson positions must run 1..n with no gaps; found %d where %d was expected.', $lesson->position(), $expected));
            }

            $expected++;
        }

        $seen = [];

        foreach ($lessons as $lesson) {
            $key = $lesson->id()->toString();

            if (array_key_exists($key, $seen)) {
                throw InvalidCurriculum::because(sprintf('Lesson %s appears more than once.', $key));
            }

            $seen[$key] = true;
        }

        foreach ($prerequisites as $prerequisite) {
            if (! array_key_exists($prerequisite->lessonId()->toString(), $seen)) {
                throw InvalidCurriculum::because(sprintf('A prerequisite names lesson %s, which the course does not have.', $prerequisite->lessonId()->toString()));
            }

            foreach ($prerequisite->requiredLessons() as $requiredLesson) {
                if (! array_key_exists($requiredLesson->toString(), $seen)) {
                    throw InvalidCurriculum::because(sprintf('Lesson %s requires %s, which the course does not have.', $prerequisite->lessonId()->toString(), $requiredLesson->toString()));
                }
            }
        }
    }

    public static function none(): self
    {
        return new self([], []);
    }

    /**
     * @param  list<Lesson>  $lessons
     * @param  list<Prerequisite>  $prerequisites
     */
    public static function of(array $lessons, array $prerequisites = []): self
    {
        return new self(array_values($lessons), array_values($prerequisites));
    }

    /**
     * @return list<Lesson>
     */
    public function lessons(): array
    {
        return $this->lessons;
    }

    /**
     * @return list<Prerequisite>
     */
    public function prerequisites(): array
    {
        return $this->prerequisites;
    }

    public function isEmpty(): bool
    {
        return $this->lessons === [];
    }

    public function count(): int
    {
        return count($this->lessons);
    }

    public function withLesson(Id $lessonId, string $title): self
    {
        if ($this->hasLesson($lessonId)) {
            throw LessonAlreadyInCourse::withId($lessonId);
        }

        return new self([...$this->lessons, new Lesson($lessonId, $title, count($this->lessons) + 1)], $this->prerequisites);
    }

    public function withRenamedLesson(Id $lessonId, string $title): self
    {
        if (! $this->hasLesson($lessonId)) {
            throw LessonNotInCourse::withId($lessonId);
        }

        $lessons = [];

        foreach ($this->lessons as $lesson) {
            $lessons[] = $lesson->is($lessonId) ? $lesson->renamed($title) : $lesson;
        }

        return new self($lessons, $this->prerequisites);
    }

    /**
     * Removes a lesson and closes the gap it leaves behind.
     *
     * A lesson that another lesson still requires cannot go: removing it would
     * leave a prerequisite pointing at nothing.
     */
    public function withoutLesson(Id $lessonId): self
    {
        if (! $this->hasLesson($lessonId)) {
            throw LessonNotInCourse::withId($lessonId);
        }

        if ($this->isRequiredByAnotherLesson($lessonId)) {
            throw PrerequisiteWouldBreak::for($lessonId);
        }

        $lessons = [];
        $position = 1;

        foreach ($this->lessons as $lesson) {
            if ($lesson->is($lessonId)) {
                continue;
            }

            $lessons[] = $lesson->position() === $position ? $lesson : $lesson->movedTo($position);
            $position++;
        }

        $prerequisites = [];

        foreach ($this->prerequisites as $prerequisite) {
            if (! $prerequisite->isFor($lessonId)) {
                $prerequisites[] = $prerequisite;
            }
        }

        return new self($lessons, $prerequisites);
    }

    public function withPrerequisite(Id $lessonId, Id $requiredLessonId): self
    {
        if (! $this->hasLesson($lessonId)) {
            throw LessonNotInCourse::withId($lessonId);
        }

        if (! $this->hasLesson($requiredLessonId)) {
            throw LessonNotInCourse::withId($requiredLessonId);
        }

        if ($lessonId->equals($requiredLessonId)) {
            throw InvalidPrerequisite::because('A lesson cannot be its own prerequisite.');
        }

        $prerequisites = [];
        $merged = false;

        foreach ($this->prerequisites as $prerequisite) {
            if (! $prerequisite->isFor($lessonId)) {
                $prerequisites[] = $prerequisite;

                continue;
            }

            if ($prerequisite->requires($requiredLessonId)) {
                throw InvalidPrerequisite::because(sprintf('Lesson %s already requires %s.', $lessonId->toString(), $requiredLessonId->toString()));
            }

            $prerequisites[] = $prerequisite->withRequired($requiredLessonId);
            $merged = true;
        }

        if (! $merged) {
            $prerequisites[] = new Prerequisite($lessonId, [$requiredLessonId]);
        }

        return new self($this->lessons, $prerequisites);
    }

    public function hasLesson(Id $lessonId): bool
    {
        foreach ($this->lessons as $lesson) {
            if ($lesson->is($lessonId)) {
                return true;
            }
        }

        return false;
    }

    public function isRequiredByAnotherLesson(Id $lessonId): bool
    {
        foreach ($this->prerequisites as $prerequisite) {
            if ($prerequisite->requires($lessonId)) {
                return true;
            }
        }

        return false;
    }
}

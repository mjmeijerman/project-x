<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain;

use Vakproef\Catalog\Domain\Event\CourseArchived;
use Vakproef\Catalog\Domain\Event\CourseDrafted;
use Vakproef\Catalog\Domain\Event\CoursePublished;
use Vakproef\Catalog\Domain\Event\LessonAdded;
use Vakproef\Catalog\Domain\Exception\ArchivedCourseCannotBeEdited;
use Vakproef\Catalog\Domain\Exception\CourseAlreadyArchived;
use Vakproef\Catalog\Domain\Exception\CourseAlreadyPublished;
use Vakproef\Catalog\Domain\Exception\CourseCannotBePublishedWithoutLessons;
use Vakproef\Catalog\Domain\Exception\InvalidCourseTitle;
use Vakproef\Catalog\Domain\Exception\PublishedCourseCannotBeEdited;
use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * A course and its curriculum.
 *
 * The aggregate owns the rules: nothing is published without a lesson, a published
 * course is extended but never cut back, an archived course is frozen, and lesson
 * positions stay contiguous. It records fact events; it never dispatches them, so
 * persistence and publication stay the caller's job.
 */
final class Course
{
    /** @var list<DomainEvent> */
    private array $events = [];

    private function __construct(
        private readonly Id $id,
        private readonly CourseCode $code,
        private string $title,
        private CourseStatus $status,
        private Curriculum $curriculum,
        private int $version,
        private readonly \DateTimeImmutable $createdAt,
        private ?\DateTimeImmutable $publishedAt,
        private ?\DateTimeImmutable $archivedAt,
    ) {}

    public static function draft(Id $id, CourseCode $code, string $title, \DateTimeImmutable $createdAt): self
    {
        $title = trim($title);

        if ($title === '') {
            throw InvalidCourseTitle::becauseEmpty();
        }

        $course = new self($id, $code, $title, CourseStatus::Draft, Curriculum::none(), 1, $createdAt, null, null);

        $course->record(new CourseDrafted(Id::generate(), $createdAt, $id, $code->toString(), $title, $course->version));

        return $course;
    }

    public static function reconstitute(
        Id $id,
        CourseCode $code,
        string $title,
        CourseStatus $status,
        Curriculum $curriculum,
        int $version,
        \DateTimeImmutable $createdAt,
        ?\DateTimeImmutable $publishedAt,
        ?\DateTimeImmutable $archivedAt,
    ): self {
        return new self($id, $code, $title, $status, $curriculum, $version, $createdAt, $publishedAt, $archivedAt);
    }

    /**
     * Extending is allowed right up to archiving: a published course may grow a
     * lesson, and the fact event carries the curriculum a consumer now needs.
     */
    public function addLesson(Id $lessonId, string $title, \DateTimeImmutable $addedAt): void
    {
        if (! $this->canBeEdited()) {
            throw ArchivedCourseCannotBeEdited::for($this->id);
        }

        $this->curriculum = $this->curriculum->withLesson($lessonId, $title);
        $this->version++;

        $this->record(new LessonAdded(
            Id::generate(),
            $addedAt,
            $this->id,
            $lessonId,
            $this->curriculum,
            $this->version,
            $this->status->value,
        ));
    }

    /**
     * Renaming keeps the identity, so it breaks no prerequisite and is allowed after
     * publication too.
     */
    public function renameLesson(Id $lessonId, string $title, \DateTimeImmutable $renamedAt): void
    {
        if (! $this->canBeEdited()) {
            throw ArchivedCourseCannotBeEdited::for($this->id);
        }

        $this->curriculum = $this->curriculum->withRenamedLesson($lessonId, $title);

        if ($this->status->isPublished()) {
            $this->version++;
            $this->record(new LessonAdded(
                Id::generate(),
                $renamedAt,
                $this->id,
                $lessonId,
                $this->curriculum,
                $this->version,
                $this->status->value,
            ));
        }
    }

    /**
     * Removing a lesson is destructive: a published course may not lose one, and a
     * draft may not lose one another lesson requires.
     */
    public function removeLesson(Id $lessonId): void
    {
        if (! $this->canRemoveLesson()) {
            throw $this->status->isArchived()
                ? ArchivedCourseCannotBeEdited::for($this->id)
                : PublishedCourseCannotBeEdited::for($this->id);
        }

        $this->curriculum = $this->curriculum->withoutLesson($lessonId);
    }

    public function declarePrerequisite(Id $lessonId, Id $requiredLessonId): void
    {
        if (! $this->canBeEdited()) {
            throw ArchivedCourseCannotBeEdited::for($this->id);
        }

        $this->curriculum = $this->curriculum->withPrerequisite($lessonId, $requiredLessonId);
    }

    public function publish(\DateTimeImmutable $publishedAt): void
    {
        if (! $this->canBeEdited()) {
            throw ArchivedCourseCannotBeEdited::for($this->id);
        }

        if ($this->status->isPublished()) {
            throw CourseAlreadyPublished::for($this->id);
        }

        if (! $this->canBePublished()) {
            throw CourseCannotBePublishedWithoutLessons::for($this->id);
        }

        $this->status = CourseStatus::Published;
        $this->publishedAt = $publishedAt;
        $this->version++;

        $this->record(new CoursePublished(Id::generate(), $publishedAt, $this->id, $this->curriculum, $this->version));
    }

    public function archive(\DateTimeImmutable $archivedAt): void
    {
        if (! $this->canBeArchived()) {
            throw CourseAlreadyArchived::for($this->id);
        }

        $this->status = CourseStatus::Archived;
        $this->archivedAt = $archivedAt;
        $this->version++;

        $this->record(new CourseArchived(Id::generate(), $archivedAt, $this->id, $this->curriculum, $this->version));
    }

    public function id(): Id
    {
        return $this->id;
    }

    /**
     * The rules as questions, so a caller asks before acting instead of learning from an
     * exception: the panel hides an action the aggregate would refuse. Every write above
     * asks the same predicate it exposes, so an answer and a throw cannot disagree.
     */
    public function canBeEdited(): bool
    {
        return ! $this->status->isArchived();
    }

    public function canRemoveLesson(): bool
    {
        return $this->canBeEdited() && ! $this->status->isPublished();
    }

    public function canBePublished(): bool
    {
        return $this->canBeEdited() && ! $this->status->isPublished() && ! $this->curriculum->isEmpty();
    }

    public function canBeArchived(): bool
    {
        return ! $this->status->isArchived();
    }

    /**
     * Whether a learner can be given a seat in this course. Only a published course can,
     * which is the same answer Enrollment's own curriculum projection gives - asked here
     * so the panel can refuse before an invitation is mailed, not after.
     */
    public function acceptsLearners(): bool
    {
        return $this->status->isPublished();
    }

    public function code(): CourseCode
    {
        return $this->code;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function status(): CourseStatus
    {
        return $this->status;
    }

    public function version(): int
    {
        return $this->version;
    }

    public function curriculum(): Curriculum
    {
        return $this->curriculum;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function publishedAt(): ?\DateTimeImmutable
    {
        return $this->publishedAt;
    }

    public function archivedAt(): ?\DateTimeImmutable
    {
        return $this->archivedAt;
    }

    /**
     * Hands the recorded fact events to the caller, and forgets them.
     *
     * @return list<DomainEvent>
     */
    public function pullEvents(): array
    {
        $events = $this->events;
        $this->events = [];

        return $events;
    }

    private function record(DomainEvent $event): void
    {
        $this->events[] = $event;
    }
}

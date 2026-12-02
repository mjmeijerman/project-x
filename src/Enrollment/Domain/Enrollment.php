<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Domain;

use Credentia\Enrollment\Domain\Event\EnrollmentCompleted;
use Credentia\Enrollment\Domain\Event\LearnerEnrolled;
use Credentia\Enrollment\Domain\Event\LessonCompleted;
use Credentia\Enrollment\Domain\Exception\EnrollmentNotActive;
use Credentia\Enrollment\Domain\Exception\LessonAlreadyCompleted;
use Credentia\Enrollment\Domain\Exception\LessonNotInCurriculum;
use Credentia\Enrollment\Domain\Exception\PrerequisitesNotMet;
use Credentia\Shared\Domain\Event\DomainEvent;
use Credentia\Shared\Domain\Id;

/**
 * One learner following one course.
 *
 * The aggregate owns its rules: no lesson in a cancelled enrollment, no lesson
 * twice, no lesson before its prerequisites, and completing the last lesson is
 * the fact that completes the enrollment. It records fact events; it never
 * dispatches them, so persistence and publication stay the caller's job.
 */
final class Enrollment
{
    /** @var list<Progress> */
    private array $progress;

    /** @var list<DomainEvent> */
    private array $events = [];

    /**
     * @param  list<Id>  $curriculum
     * @param  list<Prerequisite>  $prerequisites
     * @param  list<Progress>  $progress
     */
    private function __construct(
        private readonly Id $id,
        private readonly Id $learnerId,
        private readonly LearnerName $learnerName,
        private readonly Id $courseId,
        private readonly array $curriculum,
        private readonly array $prerequisites,
        private readonly \DateTimeImmutable $enrolledAt,
        private EnrollmentStatus $status,
        array $progress,
        private ?CompletionRecord $completion,
    ) {
        $this->progress = $progress;
    }

    /**
     * @param  list<Id>  $curriculum
     * @param  list<Prerequisite>  $prerequisites
     */
    public static function enroll(
        Id $id,
        Id $learnerId,
        LearnerName $learnerName,
        Id $courseId,
        array $curriculum,
        array $prerequisites,
        \DateTimeImmutable $enrolledAt,
    ): self {
        if ($curriculum === []) {
            throw new \InvalidArgumentException('An enrollment needs at least one lesson in its curriculum.');
        }

        $enrollment = new self(
            $id,
            $learnerId,
            $learnerName,
            $courseId,
            array_values($curriculum),
            array_values($prerequisites),
            $enrolledAt,
            EnrollmentStatus::Active,
            [],
            null,
        );

        $enrollment->record(new LearnerEnrolled(Id::generate(), $enrolledAt, $id, $learnerId, $learnerName->toString(), $courseId, count($curriculum)));

        return $enrollment;
    }

    /**
     * Rebuilds an enrollment from storage; it records nothing, because nothing new happened.
     *
     * @param  list<Id>  $curriculum
     * @param  list<Prerequisite>  $prerequisites
     * @param  list<Progress>  $progress
     */
    public static function reconstitute(
        Id $id,
        Id $learnerId,
        LearnerName $learnerName,
        Id $courseId,
        array $curriculum,
        array $prerequisites,
        \DateTimeImmutable $enrolledAt,
        EnrollmentStatus $status,
        array $progress,
        ?CompletionRecord $completion,
    ): self {
        return new self($id, $learnerId, $learnerName, $courseId, $curriculum, $prerequisites, $enrolledAt, $status, $progress, $completion);
    }

    public function completeLesson(Id $lessonId, \DateTimeImmutable $completedAt): void
    {
        if (! $this->status->isActive()) {
            throw EnrollmentNotActive::for($this->id, $this->status);
        }

        if (! $this->teaches($lessonId)) {
            throw LessonNotInCurriculum::for($this->id, $lessonId);
        }

        if ($this->hasCompleted($lessonId)) {
            throw LessonAlreadyCompleted::for($this->id, $lessonId);
        }

        foreach ($this->prerequisites as $prerequisite) {
            if ($prerequisite->appliesTo($lessonId) && ! $prerequisite->isSatisfiedBy($this->completedLessonIds())) {
                throw PrerequisitesNotMet::for($this->id, $lessonId);
            }
        }

        $this->progress[] = new Progress($this->id, $lessonId, $completedAt);
        $this->record(new LessonCompleted(Id::generate(), $completedAt, $this->id, $lessonId));

        if (count($this->progress) === count($this->curriculum)) {
            $this->status = EnrollmentStatus::Completed;
            $this->completion = new CompletionRecord($this->id, $completedAt, count($this->curriculum));
            $this->record(new EnrollmentCompleted(
                Id::generate(),
                $completedAt,
                $this->id,
                $this->learnerId,
                $this->courseId,
                $this->learnerName->toString(),
            ));
        }
    }

    public function cancel(): void
    {
        if (! $this->status->isActive()) {
            throw EnrollmentNotActive::for($this->id, $this->status);
        }

        $this->status = EnrollmentStatus::Cancelled;
    }

    public function id(): Id
    {
        return $this->id;
    }

    public function learnerId(): Id
    {
        return $this->learnerId;
    }

    public function learnerName(): LearnerName
    {
        return $this->learnerName;
    }

    public function courseId(): Id
    {
        return $this->courseId;
    }

    public function enrolledAt(): \DateTimeImmutable
    {
        return $this->enrolledAt;
    }

    public function status(): EnrollmentStatus
    {
        return $this->status;
    }

    public function completion(): ?CompletionRecord
    {
        return $this->completion;
    }

    public function isCompleted(): bool
    {
        return $this->status === EnrollmentStatus::Completed;
    }

    /**
     * @return list<Id>
     */
    public function curriculum(): array
    {
        return $this->curriculum;
    }

    /**
     * @return list<Prerequisite>
     */
    public function prerequisites(): array
    {
        return $this->prerequisites;
    }

    /**
     * @return list<Progress>
     */
    public function progress(): array
    {
        return $this->progress;
    }

    /**
     * @return list<Id>
     */
    public function completedLessonIds(): array
    {
        $completed = [];

        foreach ($this->progress as $progress) {
            $completed[] = $progress->lessonId();
        }

        return $completed;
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

    private function teaches(Id $lessonId): bool
    {
        foreach ($this->curriculum as $curriculumLesson) {
            if ($curriculumLesson->equals($lessonId)) {
                return true;
            }
        }

        return false;
    }

    private function hasCompleted(Id $lessonId): bool
    {
        foreach ($this->progress as $progress) {
            if ($progress->isFor($lessonId)) {
                return true;
            }
        }

        return false;
    }
}

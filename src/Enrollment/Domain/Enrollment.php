<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain;

use Vakproef\Enrollment\Domain\Event\EnrollmentCompleted;
use Vakproef\Enrollment\Domain\Event\EnrollmentWithdrawn;
use Vakproef\Enrollment\Domain\Event\LearnerEnrolled;
use Vakproef\Enrollment\Domain\Event\LessonCompleted;
use Vakproef\Enrollment\Domain\Event\QuizAttempted;
use Vakproef\Enrollment\Domain\Exception\AttemptTooSoon;
use Vakproef\Enrollment\Domain\Exception\EnrollmentNotActive;
use Vakproef\Enrollment\Domain\Exception\ExamNotYetAvailable;
use Vakproef\Enrollment\Domain\Exception\LessonAlreadyCompleted;
use Vakproef\Enrollment\Domain\Exception\LessonNotInCurriculum;
use Vakproef\Enrollment\Domain\Exception\LessonOutOfOrder;
use Vakproef\Enrollment\Domain\Exception\PrerequisitesNotMet;
use Vakproef\Enrollment\Domain\Quiz\Attempt;
use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;
use Vakproef\Shared\Domain\Quiz\Score;

/**
 * One learner following one course.
 *
 * The aggregate owns its rules: no lesson in a cancelled enrollment, no lesson
 * twice, no lesson before its prerequisites, and completing the last lesson is
 * the fact that completes the enrollment - unless the course ends in an exam, in
 * which case the last lesson opens the exam and passing it is the fact that
 * completes the enrollment. It records fact events; it never dispatches them, so
 * persistence and publication stay the caller's job.
 */
final class Enrollment
{
    /**
     * How long a trainee waits after a failed exam attempt before trying again.
     *
     * A domain constant, not a setting per course: retrying is a pace, not content, and
     * the same fifteen minutes apply to every course in every instance.
     */
    public const RETRY_WAIT_MINUTES = 15;

    /** @var list<Progress> */
    private array $progress;

    /** @var list<Attempt> */
    private array $attempts;

    /** @var list<DomainEvent> */
    private array $events = [];

    /**
     * @param  list<Id>  $curriculum
     * @param  list<Prerequisite>  $prerequisites
     * @param  list<Progress>  $progress
     * @param  list<Attempt>  $attempts
     * @param  array<string, string>  $lessonTitles  lesson id => the title the curriculum gave it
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
        array $attempts = [],
        private readonly array $lessonTitles = [],
    ) {
        $this->progress = $progress;
        $this->attempts = array_values($attempts);
    }

    /**
     * @param  list<Id>  $curriculum
     * @param  list<Prerequisite>  $prerequisites
     * @param  array<string, string>  $lessonTitles  lesson id => title, when the caller already has them
     */
    public static function enroll(
        Id $id,
        Id $learnerId,
        LearnerName $learnerName,
        Id $courseId,
        array $curriculum,
        array $prerequisites,
        \DateTimeImmutable $enrolledAt,
        array $lessonTitles = [],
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
            [],
            $lessonTitles,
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
     * @param  list<Attempt>  $attempts
     * @param  array<string, string>  $lessonTitles  lesson id => title, so a refusal can name the lesson that is still open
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
        array $attempts = [],
        array $lessonTitles = [],
    ): self {
        return new self($id, $learnerId, $learnerName, $courseId, $curriculum, $prerequisites, $enrolledAt, $status, $progress, $completion, $attempts, $lessonTitles);
    }

    /**
     * @param  bool  $finalExamAwaits  true when the course has a final exam: the last lesson
     *                                 then opens the exam instead of finishing the course
     */
    public function completeLesson(Id $lessonId, \DateTimeImmutable $completedAt, bool $finalExamAwaits = false): void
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

        // A declared prerequisite first: it is the course's own rule about this lesson,
        // while the order below is the shape every course has.
        foreach ($this->prerequisites as $prerequisite) {
            if ($prerequisite->appliesTo($lessonId) && ! $prerequisite->isSatisfiedBy($this->completedLessonIds())) {
                throw PrerequisitesNotMet::for($this->id, $lessonId);
            }
        }

        $this->assertEarlierLessonsAreDone($lessonId);

        $this->progress[] = new Progress($this->id, $lessonId, $completedAt);
        $this->record(new LessonCompleted(Id::generate(), $completedAt, $this->id, $lessonId));

        if (! $this->hasCompletedEveryLesson() || $finalExamAwaits) {
            return;
        }

        $this->finish($completedAt);
    }

    /**
     * Refuses a checklist tick on a lesson this learner may not work on yet.
     *
     * A tick is the learner's own record of their own work, so it is allowed on a lesson
     * that is done as well as on the open one - the point of a checklist is to go back to
     * it. What it is not allowed on is a lesson behind the order rule: "a learner cannot
     * tick lesson 12 from lesson 1" is the same road as "a learner cannot finish lesson
     * 12 from lesson 1", and the refusal is the same sentence.
     */
    public function assertLessonIsOpen(Id $lessonId): void
    {
        if (! $this->status->isActive()) {
            throw EnrollmentNotActive::for($this->id, $this->status);
        }

        if (! $this->teaches($lessonId)) {
            throw LessonNotInCurriculum::for($this->id, $lessonId);
        }

        $access = LessonSequence::forLesson($this->curriculumIds(), $this->completedIds(), $lessonId->toString(), $this->lessonTitles);

        if ($access !== null && $access->isLocked()) {
            throw LessonOutOfOrder::behind($this->id, $lessonId, $access->waitingFor ?? '');
        }
    }

    /**
     * Records one submission of a lesson quiz or of the final exam.
     *
     * A lesson quiz is formative: it completes the lesson whatever the score. The exam is
     * the opposite - only a score at or above the course's pass mark completes the course,
     * and a failed attempt opens a pause before the next one.
     */
    public function recordAttempt(Attempt $attempt, \DateTimeImmutable $at): void
    {
        if (! $this->status->isActive()) {
            throw EnrollmentNotActive::for($this->id, $this->status);
        }

        if (! $attempt->isExam()) {
            // A lesson quiz is behind the same door as the lesson itself: the curriculum
            // is walked in order, and a quiz is not a way around the lesson.
            $this->assertEarlierLessonsAreDone($attempt->ownerId());
        }

        if ($attempt->isExam()) {
            if (! $this->hasCompletedEveryLesson()) {
                throw ExamNotYetAvailable::for($this->id, count($this->progress), count($this->curriculum));
            }

            $retryAt = $this->retryAt($at);

            if ($retryAt !== null && $retryAt > $at) {
                throw AttemptTooSoon::until($retryAt);
            }
        }

        $this->attempts[] = $attempt;

        $this->record(new QuizAttempted(
            Id::generate(),
            $at,
            $this->id,
            $attempt->ownerType(),
            $attempt->ownerId(),
            $attempt->score()->basisPoints(),
            $attempt->passed(),
        ));

        if ($attempt->isExam() && $attempt->passed()) {
            $this->finish($at);
        }
    }

    /**
     * The best exam score so far, which is the one the trainee's page and the admin's
     * dashboard both show: a retry can lower an attempt, never the record.
     */
    public function bestExamScore(): ?Score
    {
        $best = null;

        foreach ($this->attempts as $attempt) {
            if (! $attempt->isExam()) {
                continue;
            }

            if ($best === null || $attempt->score()->basisPoints() > $best->basisPoints()) {
                $best = $attempt->score();
            }
        }

        return $best;
    }

    public function hasPassedExam(): bool
    {
        foreach ($this->attempts as $attempt) {
            if ($attempt->isExam() && $attempt->passed()) {
                return true;
            }
        }

        return false;
    }

    public function hasCompletedEveryLesson(): bool
    {
        return count($this->progress) === count($this->curriculum);
    }

    /**
     * When the next exam attempt opens, or null when nothing is waiting.
     */
    public function retryAt(\DateTimeImmutable $now): ?\DateTimeImmutable
    {
        $lastFailedExam = null;

        foreach ($this->attempts as $attempt) {
            if ($attempt->isExam() && ! $attempt->passed()) {
                $lastFailedExam = $attempt;
            }
        }

        if ($lastFailedExam === null) {
            return null;
        }

        return $lastFailedExam->recordedAt()->modify(sprintf('+%d minutes', self::RETRY_WAIT_MINUTES));
    }

    public function cancel(): void
    {
        if (! $this->status->isActive()) {
            throw EnrollmentNotActive::for($this->id, $this->status);
        }

        $this->status = EnrollmentStatus::Cancelled;
    }

    /**
     * The learner gives the seat back.
     *
     * The same effect as a cancellation - no lesson, no exam, a 404 on the next request -
     * recorded as its own fact, because "the trainee withdrew" and "an admin revoked" are
     * different things to look back on. The certificate that may already exist is not
     * touched: it was issued for work that was really done.
     */
    public function withdraw(\DateTimeImmutable $at): void
    {
        if (! $this->status->isActive()) {
            throw EnrollmentNotActive::for($this->id, $this->status);
        }

        $this->status = EnrollmentStatus::Withdrawn;

        $this->record(new EnrollmentWithdrawn(
            Id::generate(),
            $at,
            $this->id,
            $this->learnerId,
            $this->courseId,
        ));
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
     * @return list<Attempt>
     */
    public function attempts(): array
    {
        return $this->attempts;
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

    /**
     * What a learner may do with every lesson of this course, in curriculum order.
     *
     * The rule is `LessonSequence`'s, not this class's: the same answer decides whether a
     * write is refused and how the course page renders, so a page and a POST cannot
     * disagree about which lesson is open.
     *
     * @return list<LessonAccess>
     */
    public function lessonAccess(): array
    {
        return LessonSequence::access($this->curriculumIds(), $this->completedIds(), $this->lessonTitles);
    }

    private function record(DomainEvent $event): void
    {
        $this->events[] = $event;
    }

    private function finish(\DateTimeImmutable $at): void
    {
        $this->status = EnrollmentStatus::Completed;
        $this->completion = new CompletionRecord($this->id, $at, count($this->curriculum));
        $this->record(new EnrollmentCompleted(
            Id::generate(),
            $at,
            $this->id,
            $this->learnerId,
            $this->courseId,
            $this->learnerName->toString(),
        ));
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

    /**
     * Every lesson before this one is completed, or the refusal names the first one that
     * is not.
     *
     * The position is the curriculum's own order, which is the order the course page
     * shows: the aggregate already knows a lesson was completed, so "not yet" is a
     * question it can answer without asking anybody.
     */
    private function assertEarlierLessonsAreDone(Id $lessonId): void
    {
        $access = LessonSequence::forLesson($this->curriculumIds(), $this->completedIds(), $lessonId->toString(), $this->lessonTitles);

        // A lesson the course does not contain is refused earlier, by name: this guard is
        // about order, and an unknown lesson has no place to be out of.
        if ($access !== null && $access->isLocked()) {
            throw LessonOutOfOrder::behind($this->id, $lessonId, $access->waitingFor ?? '');
        }
    }

    /**
     * @return list<string>
     */
    private function curriculumIds(): array
    {
        $ids = [];

        foreach ($this->curriculum as $lesson) {
            $ids[] = $lesson->toString();
        }

        return $ids;
    }

    /**
     * @return list<string>
     */
    private function completedIds(): array
    {
        $ids = [];

        foreach ($this->progress as $progress) {
            $ids[] = $progress->lessonId()->toString();
        }

        return $ids;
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

<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Domain\Event;

use Credentia\Enrollment\Domain\Prerequisite;
use Credentia\Shared\Domain\Event\DomainEvent;
use Credentia\Shared\Domain\Id;

/**
 * Intent event: someone asked to enrol a learner. The controller dispatches it;
 * a listener turns it into the EnrollLearner command.
 */
final readonly class EnrollmentRequested implements DomainEvent
{
    /**
     * @param  list<Id>  $curriculum
     * @param  list<Prerequisite>  $prerequisites
     */
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $enrollmentId,
        private Id $learnerId,
        private Id $courseId,
        private array $curriculum,
        private array $prerequisites,
    ) {}

    public function eventId(): Id
    {
        return $this->eventId;
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function eventName(): string
    {
        return 'enrollment.enrollment_requested';
    }

    public function enrollmentId(): Id
    {
        return $this->enrollmentId;
    }

    public function learnerId(): Id
    {
        return $this->learnerId;
    }

    public function courseId(): Id
    {
        return $this->courseId;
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
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $prerequisites = [];

        foreach ($this->prerequisites as $prerequisite) {
            $required = [];

            foreach ($prerequisite->requiredLessons() as $requiredLesson) {
                $required[] = $requiredLesson->toString();
            }

            $prerequisites[] = [
                'lesson_id' => $prerequisite->lessonId()->toString(),
                'required_lesson_ids' => $required,
            ];
        }

        $curriculum = [];

        foreach ($this->curriculum as $lessonId) {
            $curriculum[] = $lessonId->toString();
        }

        return [
            'enrollment_id' => $this->enrollmentId->toString(),
            'learner_id' => $this->learnerId->toString(),
            'course_id' => $this->courseId->toString(),
            'curriculum' => $curriculum,
            'prerequisites' => $prerequisites,
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}

<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Domain\Event;

use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Intent: an admin asked to invite someone, from a course or from the trainee list.
 *
 * The ids come from the caller so that a retry of the same click cannot mint a second
 * account: the enrolment seat is reserved here, before anybody has a password.
 *
 * The title travels with the ids because one of the two mails is about a course and the
 * person reading it has never seen this instance's catalogue: "a course is ready for
 * you" asks them to go and find out which one. The panel has the title in hand when it
 * dispatches this; the trainee context cannot look it up without reading another
 * context's table.
 */
final readonly class TraineeInvitationRequested implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $traineeId,
        private string $name,
        private string $email,
        private ?Id $courseId,
        private ?Id $enrollmentId,
        private ?string $courseTitle,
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
        return 'trainee.trainee_invitation_requested';
    }

    public function traineeId(): Id
    {
        return $this->traineeId;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function email(): string
    {
        return $this->email;
    }

    public function courseId(): ?Id
    {
        return $this->courseId;
    }

    public function enrollmentId(): ?Id
    {
        return $this->enrollmentId;
    }

    public function courseTitle(): ?string
    {
        return $this->courseTitle;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'trainee_id' => $this->traineeId->toString(),
            'name' => $this->name,
            'email' => $this->email,
            'course_id' => $this->courseId?->toString(),
            'enrollment_id' => $this->enrollmentId?->toString(),
            'course_title' => $this->courseTitle,
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}

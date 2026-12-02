<?php

declare(strict_types=1);

namespace Credentia\Certification\Domain\Event;

use Credentia\Shared\Domain\Event\DomainEvent;
use Credentia\Shared\Domain\Id;

/**
 * Fact event: the certificate exists, and the number on it can be checked.
 */
final readonly class CertificateIssued implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $certificateId,
        private string $number,
        private Id $learnerId,
        private Id $courseId,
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
        return 'certification.certificate_issued';
    }

    public function certificateId(): Id
    {
        return $this->certificateId;
    }

    public function number(): string
    {
        return $this->number;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'certificate_id' => $this->certificateId->toString(),
            'number' => $this->number,
            'learner_id' => $this->learnerId->toString(),
            'course_id' => $this->courseId->toString(),
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}

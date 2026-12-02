<?php

declare(strict_types=1);

namespace Credentia\Certification\Domain\Event;

use Credentia\Shared\Domain\Event\DomainEvent;
use Credentia\Shared\Domain\Id;

/**
 * Fact event: the certificate still exists and still has its number, and it no longer
 * states a qualification. A consumer that caches "valid" has to act on this one.
 */
final readonly class CertificateRevoked implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $certificateId,
        private string $number,
        private string $reason,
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
        return 'certification.certificate_revoked';
    }

    public function certificateId(): Id
    {
        return $this->certificateId;
    }

    public function number(): string
    {
        return $this->number;
    }

    public function reason(): string
    {
        return $this->reason;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'certificate_id' => $this->certificateId->toString(),
            'number' => $this->number,
            'reason' => $this->reason,
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}

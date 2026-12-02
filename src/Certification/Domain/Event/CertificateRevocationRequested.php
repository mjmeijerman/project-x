<?php

declare(strict_types=1);

namespace Credentia\Certification\Domain\Event;

use Credentia\Shared\Domain\Event\DomainEvent;
use Credentia\Shared\Domain\Id;

/**
 * Intent event: an admin asked to withdraw a certificate. The controller and the panel
 * dispatch it; a listener turns it into the RevokeCertificate command.
 */
final readonly class CertificateRevocationRequested implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $certificateId,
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
        return 'certification.certificate_revocation_requested';
    }

    public function certificateId(): Id
    {
        return $this->certificateId;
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
            'reason' => $this->reason,
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}

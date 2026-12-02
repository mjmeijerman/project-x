<?php

declare(strict_types=1);

namespace Tests\Support;

use Credentia\Shared\Domain\Event\DomainEvent;
use Credentia\Shared\Domain\Id;

final readonly class TestDomainEvent implements DomainEvent
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        private string $eventName,
        private ?Id $eventId = null,
        private ?\DateTimeImmutable $occurredAt = null,
        private array $payload = [],
    ) {}

    public function eventId(): Id
    {
        return $this->eventId ?? Id::generate();
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt ?? new \DateTimeImmutable('2026-01-01 12:00:00', new \DateTimeZone('UTC'));
    }

    public function eventName(): string
    {
        return $this->eventName;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return $this->payload;
    }
}

<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Event;

use Vakproef\Shared\Domain\Feature\Feature;
use Vakproef\Shared\Domain\Id;

/**
 * Fact event: this instance now has the feature on or off.
 *
 * Published from the shared outbox like every other fact. Nothing consumes it today -
 * the panel reads the row - but an operator who asks "when did translations go off"
 * reads it out of the outbox, which is the same answer every other fact gives.
 */
final readonly class FeatureToggled implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Feature $feature,
        private bool $enabled,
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
        return 'feature.toggled';
    }

    public function feature(): Feature
    {
        return $this->feature;
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'feature' => $this->feature->value,
            'enabled' => $this->enabled,
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}

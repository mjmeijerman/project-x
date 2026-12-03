<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Event;

use Vakproef\Shared\Domain\Feature\Feature;
use Vakproef\Shared\Domain\Id;

/**
 * Intent event: an admin asked for a feature to be on or off.
 *
 * Dispatched by the features page in the panel and by nothing else. It carries the
 * feature by name and the state asked for, so a replay cannot infer a toggle from
 * "what it was before".
 */
final readonly class FeatureToggleRequested implements DomainEvent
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
        return 'feature.toggle_requested';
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

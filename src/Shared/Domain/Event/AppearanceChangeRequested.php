<?php

declare(strict_types=1);

namespace Credentia\Shared\Domain\Event;

use Credentia\Shared\Domain\Id;
use Credentia\Shared\Domain\Theme\ThemeTokens;

/**
 * Intent event: an admin asked for this instance to look like this.
 *
 * Dispatched by the appearance page in the panel and by nothing else. It never
 * leaves the shared layer, and a listener turns it into exactly one command.
 */
final readonly class AppearanceChangeRequested implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private string $instance,
        private ThemeTokens $tokens,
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
        return 'appearance.change_requested';
    }

    public function instance(): string
    {
        return $this->instance;
    }

    public function tokens(): ThemeTokens
    {
        return $this->tokens;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'instance' => $this->instance,
            'tokens' => $this->tokens->toArray(),
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}

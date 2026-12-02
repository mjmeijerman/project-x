<?php

declare(strict_types=1);

namespace Credentia\Shared\Domain\Event;

use Credentia\Shared\Domain\Id;
use Credentia\Shared\Domain\Theme\ThemeTokens;

/**
 * Fact event: this instance now looks like this.
 *
 * Recorded by the Appearance aggregate and written to the shared outbox in the same
 * transaction as the row, so a rolled-back save never announces a look that is not
 * there. The token set travels in full: a consumer (a cache warmer, a mail template,
 * a static site) never calls back to ask what the colours are.
 */
final readonly class AppearanceChanged implements DomainEvent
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
        return 'appearance.changed';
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

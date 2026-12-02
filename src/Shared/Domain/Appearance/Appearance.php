<?php

declare(strict_types=1);

namespace Credentia\Shared\Domain\Appearance;

use Credentia\Shared\Domain\Event\AppearanceChanged;
use Credentia\Shared\Domain\Event\DomainEvent;
use Credentia\Shared\Domain\Exception\InvalidTheme;
use Credentia\Shared\Domain\Id;
use Credentia\Shared\Domain\Theme\ThemeTokens;

/**
 * The appearance of one instance: the token set an admin saved, and the logo that
 * belongs to it.
 *
 * The aggregate owns the rule the configuration cannot: a saved token set is the
 * same closed set ThemeTokens validates, so a value that could not be configured
 * cannot be saved either. It records fact events and never dispatches them.
 */
final class Appearance
{
    /** @var list<DomainEvent> */
    private array $events = [];

    private function __construct(
        private readonly string $instance,
        private ThemeTokens $tokens,
    ) {}

    /**
     * The first save of this instance: the row did not exist, so this *is* the change.
     */
    public static function apply(string $instance, ThemeTokens $tokens, \DateTimeImmutable $appliedAt): self
    {
        $appearance = new self(self::assertInstance($instance), $tokens);
        $appearance->record(new AppearanceChanged(Id::generate(), $appliedAt, $appearance->instance, $tokens));

        return $appearance;
    }

    /**
     * A row that was read back: no event, because nothing happened this time.
     */
    public static function reconstitute(string $instance, ThemeTokens $tokens): self
    {
        return new self(self::assertInstance($instance), $tokens);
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
     * Saving the same set twice is not a change: no event, no outbox row, and the
     * admin's second click on Save costs nothing.
     */
    public function changeTo(ThemeTokens $tokens, \DateTimeImmutable $changedAt): void
    {
        if ($this->tokens->equals($tokens)) {
            return;
        }

        $this->tokens = $tokens;

        $this->record(new AppearanceChanged(Id::generate(), $changedAt, $this->instance, $tokens));
    }

    /**
     * @return list<DomainEvent>
     */
    public function pullEvents(): array
    {
        $events = $this->events;
        $this->events = [];

        return $events;
    }

    private function record(DomainEvent $event): void
    {
        $this->events[] = $event;
    }

    private static function assertInstance(string $instance): string
    {
        $instance = trim($instance);

        if ($instance === '') {
            throw InvalidTheme::because('the appearance row needs the instance it belongs to.');
        }

        return $instance;
    }
}

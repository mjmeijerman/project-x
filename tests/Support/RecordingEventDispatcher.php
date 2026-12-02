<?php

declare(strict_types=1);

namespace Tests\Support;

use Credentia\Shared\Application\EventDispatcher;
use Credentia\Shared\Domain\Event\DomainEvent;

/**
 * Wraps the real dispatcher and records what was dispatched, in the order it was
 * dispatched in. Listener registration order is not a contract, the dispatch order
 * of the chain is.
 */
final class RecordingEventDispatcher implements EventDispatcher
{
    /**
     * @var list<class-string<DomainEvent>>
     */
    private array $names = [];

    public function __construct(private readonly EventDispatcher $inner) {}

    public function dispatch(DomainEvent $event): void
    {
        $this->names[] = $event::class;

        $this->inner->dispatch($event);
    }

    public function depth(): int
    {
        return $this->inner->depth();
    }

    /**
     * @return list<class-string<DomainEvent>>
     */
    public function names(): array
    {
        return $this->names;
    }
}

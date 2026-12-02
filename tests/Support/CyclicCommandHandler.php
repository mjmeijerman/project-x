<?php

declare(strict_types=1);

namespace Tests\Support;

use Credentia\Shared\Application\CommandHandler;
use Credentia\Shared\Application\EventDispatcher;
use Credentia\Shared\Domain\Command\Command;
use Credentia\Shared\Domain\Event\DomainEvent;

/**
 * A command whose handling emits the event that led to it: the loop the depth
 * guard exists for.
 */
final readonly class CyclicCommandHandler implements CommandHandler
{
    public function __construct(
        private EventDispatcher $events,
        private DomainEvent $event,
    ) {}

    public function handle(Command $command): void
    {
        $this->events->dispatch($this->event);
    }
}

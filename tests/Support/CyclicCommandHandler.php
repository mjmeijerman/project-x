<?php

declare(strict_types=1);

namespace Tests\Support;

use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Event\DomainEvent;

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

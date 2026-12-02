<?php

declare(strict_types=1);

namespace Credentia\Shared\Infrastructure;

use Credentia\Shared\Application\ChainGuard;
use Credentia\Shared\Application\CorrelationContext;
use Credentia\Shared\Application\EventDispatcher;
use Credentia\Shared\Domain\Event\DomainEvent;
use Credentia\Shared\Domain\Exception\EventChainTooDeep;
use Illuminate\Contracts\Events\Dispatcher as IlluminateDispatcher;
use Psr\Log\LoggerInterface;

/**
 * Dispatches a domain event in-process, one depth step and one log line at a time.
 *
 * The depth counter is entered before the listeners run and left in a finally, so
 * an EventChainTooDeep unwinds the whole chain and leaves the counter where it was.
 */
final readonly class IlluminateEventDispatcher implements EventDispatcher
{
    public function __construct(
        private IlluminateDispatcher $events,
        private ChainGuard $guard,
        private CorrelationContext $correlation,
        private LoggerInterface $log,
    ) {}

    public function dispatch(DomainEvent $event): void
    {
        $this->guard->enter();

        try {
            $this->log->info('domain event dispatched', [
                'event' => $event->eventName(),
                'event_id' => $event->eventId()->toString(),
                'correlation_id' => $this->correlation->current()->toString(),
                'depth' => $this->guard->depth(),
            ]);

            $this->events->dispatch($event);
        } catch (EventChainTooDeep $tooDeep) {
            $this->log->error('event chain too deep', [
                'correlation_id' => $this->correlation->current()->toString(),
                'depth' => $this->guard->depth(),
                'max_depth' => $this->guard->maxDepth(),
            ]);

            throw $tooDeep;
        } finally {
            $this->guard->leave();
        }
    }

    public function depth(): int
    {
        return $this->guard->depth();
    }
}

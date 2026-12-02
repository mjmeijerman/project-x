<?php

declare(strict_types=1);

namespace Credentia\Shared\Application;

use Credentia\Shared\Domain\Event\DomainEvent;

/**
 * Records a fact event in the same transaction as the aggregate change.
 *
 * Implementations write to the context's own outbox table; the relay publishes
 * from there. Recording and the aggregate must share a transaction, otherwise a
 * rolled-back command leaves a message about something that never happened.
 */
interface Outbox
{
    public function record(DomainEvent $event): void;
}

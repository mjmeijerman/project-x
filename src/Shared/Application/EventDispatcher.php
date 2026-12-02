<?php

declare(strict_types=1);

namespace Credentia\Shared\Application;

use Credentia\Shared\Domain\Event\DomainEvent;

/**
 * Port for publishing a domain event in-process.
 *
 * Every event a request causes goes through here, which is what makes the depth
 * guard and the correlation id the same for all of them.
 */
interface EventDispatcher
{
    public function dispatch(DomainEvent $event): void;

    public function depth(): int;
}

<?php

declare(strict_types=1);

namespace Credentia\Shared\Domain\Command;

/**
 * A request to change one aggregate.
 *
 * Never crosses a bounded context (see ADR-0003): a command is dispatched from an
 * event listener in the context that owns the aggregate, and from nowhere else.
 */
interface Command
{
    public function commandName(): string;
}

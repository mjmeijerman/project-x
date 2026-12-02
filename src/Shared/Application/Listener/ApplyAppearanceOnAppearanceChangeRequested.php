<?php

declare(strict_types=1);

namespace Credentia\Shared\Application\Listener;

use Credentia\Shared\Application\Command\ApplyAppearance;
use Credentia\Shared\Application\CommandBus;
use Credentia\Shared\Domain\Event\AppearanceChangeRequested;

/**
 * The one listener for the appearance intent: one request, one command.
 */
final readonly class ApplyAppearanceOnAppearanceChangeRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(AppearanceChangeRequested $event): void
    {
        $this->commands->dispatch(new ApplyAppearance($event->instance(), $event->tokens()));
    }
}

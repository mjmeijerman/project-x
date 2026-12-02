<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Listener;

use Vakproef\Shared\Application\Command\ApplyAppearance;
use Vakproef\Shared\Application\CommandBus;
use Vakproef\Shared\Domain\Event\AppearanceChangeRequested;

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

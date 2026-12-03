<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Listener;

use Vakproef\Shared\Application\Command\ToggleFeature;
use Vakproef\Shared\Application\CommandBus;
use Vakproef\Shared\Domain\Event\FeatureToggleRequested;

/**
 * The one listener for the feature intent: one request, one command.
 */
final readonly class ToggleFeatureOnFeatureToggleRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(FeatureToggleRequested $event): void
    {
        $this->commands->dispatch(new ToggleFeature($event->feature(), $event->enabled()));
    }
}

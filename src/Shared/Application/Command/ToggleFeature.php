<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Command;

use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Feature\Feature;

/**
 * Dispatched by the listener on FeatureToggleRequested, and by nothing else.
 */
final readonly class ToggleFeature implements Command
{
    public function __construct(public Feature $feature, public bool $enabled) {}

    public function commandName(): string
    {
        return 'feature.toggle_feature';
    }
}

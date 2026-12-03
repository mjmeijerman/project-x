<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Feature;

use Vakproef\Shared\Domain\Feature\Feature;
use Vakproef\Shared\Domain\Feature\FeatureRepository;

/**
 * Is this feature on right now - the one question the panel and the routes ask.
 *
 * Memoised per instance: the same switch is asked a few times while a panel page renders
 * (nav items, page guard) and one read answers all of them. Bound as a plain binding and
 * not a singleton, so nothing caches a decision across requests: an admin who switches a
 * feature off sees the entry disappear on the very next request.
 */
final class EnabledFeatures
{
    /** @var array<string, bool>|null */
    private ?array $states = null;

    public function __construct(private readonly FeatureRepository $features) {}

    public function isEnabled(Feature $feature): bool
    {
        if ($this->states === null) {
            $this->states = $this->features->states();
        }

        return $this->states[$feature->value] ?? $feature->isEnabledByDefault();
    }

    /**
     * @return array<string, bool>
     */
    public function all(): array
    {
        if ($this->states === null) {
            $this->states = $this->features->states();
        }

        return $this->states;
    }
}

<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Feature;

use Vakproef\Shared\Domain\Feature\Feature;
use Vakproef\Shared\Domain\Feature\FeatureRepository;

/**
 * Rows in the shared schema, with the enum holding the defaults.
 *
 * A missing row is not an error and not an off switch: it means nobody has decided, and
 * the feature answers what its definition says. Reading therefore never inserts;
 * store() does, once an admin touches it.
 */
final readonly class EloquentFeatureRepository implements FeatureRepository
{
    /**
     * @return array<string, bool>
     */
    public function states(): array
    {
        $stored = FeatureRecord::query()->pluck('enabled', 'key');

        $states = [];

        foreach (Feature::all() as $feature) {
            $states[$feature->value] = array_key_exists($feature->value, $stored->all())
                ? (bool) $stored[$feature->value]
                : $feature->isEnabledByDefault();
        }

        return $states;
    }

    public function isEnabled(Feature $feature): bool
    {
        return $this->states()[$feature->value] ?? $feature->isEnabledByDefault();
    }

    public function store(Feature $feature, bool $enabled, \DateTimeImmutable $at): void
    {
        FeatureRecord::query()->updateOrCreate(
            ['key' => $feature->value],
            ['enabled' => $enabled, 'updated_at' => $at],
        );
    }
}

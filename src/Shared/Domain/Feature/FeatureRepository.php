<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Feature;

/**
 * The switches a request can read and a command can write.
 *
 * One port for both directions because there is one table and one meaning: reading is
 * "is it on, or has nobody turned it", writing is "somebody decided".
 */
interface FeatureRepository
{
    /**
     * Key => enabled, for every feature; a feature without a row answers its default.
     *
     * @return array<string, bool>
     */
    public function states(): array;

    public function isEnabled(Feature $feature): bool;

    public function store(Feature $feature, bool $enabled, \DateTimeImmutable $at): void;
}

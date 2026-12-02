<?php

declare(strict_types=1);

namespace Credentia\Shared\Domain\Appearance;

/**
 * The appearance row of this instance, if an admin ever saved one.
 *
 * A port: the aggregate does not know whether the row lives in the shared schema,
 * in a cache or in a test double. A deployment with no row renders the shipped
 * values from configuration, so an existing instance does not change on deploy.
 */
interface AppearanceRepository
{
    public function load(string $instance): ?Appearance;

    public function save(Appearance $appearance): void;
}

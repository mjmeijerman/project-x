<?php

declare(strict_types=1);

namespace Credentia\Shared\Domain;

/**
 * Port for reading the current time.
 *
 * The domain never calls time(), date() or Carbon: everything that depends on
 * "now" takes this port, so rules such as certificate validity and exam
 * deadlines are testable without sleeping.
 */
interface Clock
{
    public function now(): \DateTimeImmutable;
}

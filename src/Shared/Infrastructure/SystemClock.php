<?php

declare(strict_types=1);

namespace Credentia\Shared\Infrastructure;

use Credentia\Shared\Domain\Clock;

/**
 * Production Clock: the one place in the codebase that is allowed to ask the
 * system what time it is.
 */
final readonly class SystemClock implements Clock
{
    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
}

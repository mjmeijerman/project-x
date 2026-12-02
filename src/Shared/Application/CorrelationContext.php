<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application;

use Vakproef\Shared\Domain\Id;

/**
 * The one id that follows an incoming request through every event, command and
 * log line it causes, and that the outbox inherits for its async continuation.
 */
interface CorrelationContext
{
    public function start(?string $correlationId = null): Id;

    public function current(): Id;

    public function clear(): void;
}

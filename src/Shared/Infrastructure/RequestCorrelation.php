<?php

declare(strict_types=1);

namespace Credentia\Shared\Infrastructure;

use Credentia\Shared\Application\CorrelationContext;
use Credentia\Shared\Domain\Id;
use Illuminate\Support\Facades\Context;

/**
 * One correlation id per incoming request, shared with the log context so every
 * line written during the chain carries it without the caller passing it around.
 */
final class RequestCorrelation implements CorrelationContext
{
    private ?Id $correlationId = null;

    public function start(?string $correlationId = null): Id
    {
        $this->correlationId = $correlationId === null
            ? Id::generate()
            : Id::fromString($correlationId);

        Context::add('correlation_id', $this->correlationId->toString());

        return $this->correlationId;
    }

    public function current(): Id
    {
        return $this->correlationId ??= Id::generate();
    }

    public function clear(): void
    {
        $this->correlationId = null;
    }
}

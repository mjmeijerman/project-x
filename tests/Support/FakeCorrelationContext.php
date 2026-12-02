<?php

declare(strict_types=1);

namespace Tests\Support;

use Credentia\Shared\Application\CorrelationContext;
use Credentia\Shared\Domain\Id;

final class FakeCorrelationContext implements CorrelationContext
{
    private ?Id $correlationId;

    public function __construct(?Id $correlationId = null)
    {
        $this->correlationId = $correlationId;
    }

    public function start(?string $correlationId = null): Id
    {
        return $this->correlationId = $correlationId === null ? Id::generate() : Id::fromString($correlationId);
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

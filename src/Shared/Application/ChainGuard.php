<?php

declare(strict_types=1);

namespace Credentia\Shared\Application;

use Credentia\Shared\Domain\Exception\EventChainTooDeep;

/**
 * Counts the dispatches one incoming request causes.
 *
 * Pure PHP on purpose: the counter is the rule, the Laravel dispatcher is only
 * one thing that uses it, and this way the rule is testable without a framework.
 */
final class ChainGuard
{
    private int $depth = 0;

    public function __construct(private readonly int $maxDepth)
    {
        if ($maxDepth < 1) {
            throw new \InvalidArgumentException('The maximum event chain depth must be at least 1.');
        }
    }

    /**
     * Enters one dispatch, and throws (leaving the counter as it was) past the limit.
     */
    public function enter(): void
    {
        $this->depth++;

        if ($this->depth > $this->maxDepth) {
            $this->depth--;

            throw EventChainTooDeep::at($this->maxDepth);
        }
    }

    public function leave(): void
    {
        $this->depth = max(0, $this->depth - 1);
    }

    public function depth(): int
    {
        return $this->depth;
    }

    public function maxDepth(): int
    {
        return $this->maxDepth;
    }

    public function reset(): void
    {
        $this->depth = 0;
    }
}

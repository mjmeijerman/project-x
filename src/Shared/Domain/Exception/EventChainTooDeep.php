<?php

declare(strict_types=1);

namespace Credentia\Shared\Domain\Exception;

/**
 * The event chain passed EVENT_CHAIN_MAX_DEPTH.
 *
 * Thrown instead of looping or truncating: a chain that reaches the limit is a
 * design problem to look at, not something to swallow.
 */
final class EventChainTooDeep extends \RuntimeException
{
    public static function at(int $maxDepth): self
    {
        return new self(sprintf(
            'The event chain reached its maximum depth of %d. A listener dispatches more work than one request may carry; raise EVENT_CHAIN_MAX_DEPTH only with an ADR.',
            $maxDepth,
        ));
    }
}

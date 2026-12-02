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

    /**
     * A machine code, like every domain exception carries: a 500 without a code is a
     * log line nobody can group. It is not a DomainRuleViolation, so the presenter
     * never turns it into a friendly 409.
     */
    public function errorCode(): string
    {
        return 'event_chain_too_deep';
    }
}

<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Exception;

/**
 * A fact left its context and the context that received it refused it.
 *
 * The relay marks the row failed and keeps going, which is right for a scheduler and
 * useless for the person who is looking at the screen: in-request, the refusal has to
 * arrive as the same sentence and the same code as it would from a direct call. This is
 * that bridge - the original code travels with it, so the panel and the API answer one
 * sentence per refusal and this class adds no vocabulary of its own.
 *
 * Its own code is the one it falls back to when there is nothing to carry, which keeps
 * the exception catalogue's rule intact: every code is reachable without state.
 */
final class RelayedFactRefused extends \RuntimeException implements DomainRuleViolation
{
    public const CODE = 'relayed_fact_refused';

    private function __construct(string $reason, private readonly ?string $refusalCode)
    {
        parent::__construct($reason);
    }

    public static function because(string $reason, string $code): self
    {
        return new self($reason, $code);
    }

    public function errorCode(): string
    {
        return $this->refusalCode ?? self::CODE;
    }
}

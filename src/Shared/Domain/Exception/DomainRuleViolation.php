<?php

declare(strict_types=1);

namespace Credentia\Shared\Domain\Exception;

/**
 * A rule the domain enforces was broken by a well-formed request.
 *
 * The HTTP layer maps it to 409 Conflict: the request was valid, the state was
 * not. It is an interface, not a base class, so every violation keeps its own
 * final exception type and its own named factory.
 */
interface DomainRuleViolation extends \Throwable
{
    public function errorCode(): string;
}

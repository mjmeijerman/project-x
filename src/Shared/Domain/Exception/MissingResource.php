<?php

declare(strict_types=1);

namespace Credentia\Shared\Domain\Exception;

/**
 * A well-formed request that names something the instance does not have.
 *
 * The sibling of DomainRuleViolation, and the other half of the catalogue: the HTTP
 * layer maps this one to 404, a violation to 409, and anything else keeps its 500.
 * An interface, not a base class, so a not-found keeps its own final type.
 */
interface MissingResource extends \Throwable
{
    public function errorCode(): string;
}

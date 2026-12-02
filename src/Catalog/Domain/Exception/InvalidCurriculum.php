<?php

declare(strict_types=1);

namespace Credentia\Catalog\Domain\Exception;

use Credentia\Shared\Domain\Exception\DomainRuleViolation;

/**
 * A curriculum that would be unreadable: a gap in the positions, a lesson twice,
 * a prerequisite naming a lesson the course does not have.
 */
final class InvalidCurriculum extends \RuntimeException implements DomainRuleViolation
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }

    public function errorCode(): string
    {
        return 'invalid_curriculum';
    }
}

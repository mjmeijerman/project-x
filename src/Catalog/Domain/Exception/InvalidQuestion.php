<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Exception;

use Vakproef\Shared\Domain\Exception\DomainRuleViolation;

/**
 * A question that cannot be asked or cannot be scored.
 */
final class InvalidQuestion extends \RuntimeException implements DomainRuleViolation
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }

    public function errorCode(): string
    {
        return 'invalid_question';
    }
}

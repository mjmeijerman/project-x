<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Exception;

use Vakproef\Shared\Domain\Exception\DomainRuleViolation;

final class InvalidPrerequisite extends \RuntimeException implements DomainRuleViolation
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }

    public function errorCode(): string
    {
        return 'invalid_prerequisite';
    }
}

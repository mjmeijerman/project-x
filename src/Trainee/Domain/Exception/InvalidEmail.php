<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Domain\Exception;

use Vakproef\Shared\Domain\Exception\DomainRuleViolation;

final class InvalidEmail extends \InvalidArgumentException implements DomainRuleViolation
{
    public static function becauseItIsNotAnAddress(string $value): self
    {
        return new self(sprintf('"%s" is not an e-mail address.', $value));
    }

    public function errorCode(): string
    {
        return 'invalid_email';
    }
}

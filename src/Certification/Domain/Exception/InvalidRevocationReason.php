<?php

declare(strict_types=1);

namespace Vakproef\Certification\Domain\Exception;

use Vakproef\Shared\Domain\Exception\DomainRuleViolation;

final class InvalidRevocationReason extends \RuntimeException implements DomainRuleViolation
{
    public static function becauseEmpty(): self
    {
        return new self('Revoking a certificate needs a reason.');
    }

    public static function becauseTooLong(int $maxLength): self
    {
        return new self(sprintf('The reason for a revocation cannot be longer than %d characters.', $maxLength));
    }

    public function errorCode(): string
    {
        return 'invalid_revocation_reason';
    }
}

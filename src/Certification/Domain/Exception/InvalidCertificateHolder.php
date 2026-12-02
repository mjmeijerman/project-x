<?php

declare(strict_types=1);

namespace Credentia\Certification\Domain\Exception;

use Credentia\Shared\Domain\Exception\DomainRuleViolation;

final class InvalidCertificateHolder extends \RuntimeException implements DomainRuleViolation
{
    public static function becauseEmpty(): self
    {
        return new self('A certificate needs the name of the person it belongs to.');
    }

    public static function becauseTooLong(int $maxLength): self
    {
        return new self(sprintf('The name on a certificate cannot be longer than %d characters.', $maxLength));
    }

    public function errorCode(): string
    {
        return 'invalid_certificate_holder';
    }
}

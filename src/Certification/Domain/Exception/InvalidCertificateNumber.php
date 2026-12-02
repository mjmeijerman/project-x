<?php

declare(strict_types=1);

namespace Credentia\Certification\Domain\Exception;

use Credentia\Shared\Domain\Exception\DomainRuleViolation;

final class InvalidCertificateNumber extends \RuntimeException implements DomainRuleViolation
{
    public static function becauseOfFormat(string $value): self
    {
        return new self(sprintf('"%s" is not a certificate number of the form CERT-2026-000123.', $value));
    }

    public static function becauseOfYear(int $year): self
    {
        return new self(sprintf('%d is not a year a certificate can be issued in.', $year));
    }

    public static function becauseOfSequence(int $sequence): self
    {
        return new self(sprintf('%d is not a sequence a certificate number can carry.', $sequence));
    }

    public function errorCode(): string
    {
        return 'invalid_certificate_number';
    }
}

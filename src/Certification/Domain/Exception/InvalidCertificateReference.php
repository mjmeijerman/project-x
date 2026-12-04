<?php

declare(strict_types=1);

namespace Vakproef\Certification\Domain\Exception;

use Vakproef\Shared\Domain\Exception\DomainRuleViolation;

final class InvalidCertificateReference extends \RuntimeException implements DomainRuleViolation
{
    public static function becauseOfFormat(string $value): self
    {
        return new self(sprintf('"%s" is not a certificate reference of the form CERT-2026-7F6K-9QX2.', $value));
    }

    public static function becauseOfYear(int $year): self
    {
        return new self(sprintf('%d is not a year a certificate can be issued in.', $year));
    }

    public static function becauseOfByte(int $byte): self
    {
        return new self(sprintf('%d is not a byte a reference character can be drawn from.', $byte));
    }

    public static function becauseOfEntropy(int $draws): self
    {
        return new self(sprintf('The byte source drew nothing usable in %d draws.', $draws));
    }

    public function errorCode(): string
    {
        return 'invalid_certificate_reference';
    }
}

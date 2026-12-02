<?php

declare(strict_types=1);

namespace Credentia\Certification\Domain\Exception;

use Credentia\Certification\Domain\CertificateNumber;
use Credentia\Shared\Domain\Exception\DomainRuleViolation;

final class CertificateAlreadyRevoked extends \RuntimeException implements DomainRuleViolation
{
    public static function for(CertificateNumber $number): self
    {
        return new self(sprintf('Certificate %s was already revoked.', $number->toString()));
    }

    public function errorCode(): string
    {
        return 'certificate_already_revoked';
    }
}

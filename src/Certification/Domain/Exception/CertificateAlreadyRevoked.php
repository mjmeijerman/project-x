<?php

declare(strict_types=1);

namespace Vakproef\Certification\Domain\Exception;

use Vakproef\Certification\Domain\CertificateReference;
use Vakproef\Shared\Domain\Exception\DomainRuleViolation;

final class CertificateAlreadyRevoked extends \RuntimeException implements DomainRuleViolation
{
    public static function for(CertificateReference $reference): self
    {
        return new self(sprintf('Certificate %s was already revoked.', $reference->toString()));
    }

    public function errorCode(): string
    {
        return 'certificate_already_revoked';
    }
}

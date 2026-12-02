<?php

declare(strict_types=1);

namespace Credentia\Certification\Domain\Exception;

use Credentia\Shared\Domain\Exception\DomainRuleViolation;
use Credentia\Shared\Domain\Id;

final class CertificateAlreadyIssued extends \RuntimeException implements DomainRuleViolation
{
    public static function for(Id $learnerId, Id $courseId): self
    {
        return new self(sprintf('Learner %s already holds a certificate for course %s.', $learnerId->toString(), $courseId->toString()));
    }

    public function errorCode(): string
    {
        return 'certificate_already_issued';
    }
}

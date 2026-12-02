<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Domain\Exception;

use Credentia\Enrollment\Domain\EnrollmentStatus;
use Credentia\Shared\Domain\Exception\DomainRuleViolation;
use Credentia\Shared\Domain\Id;

final class EnrollmentNotActive extends \RuntimeException implements DomainRuleViolation
{
    public static function for(Id $enrollmentId, EnrollmentStatus $status): self
    {
        return new self(sprintf('Enrollment %s is %s; only an active enrollment can change.', $enrollmentId->toString(), $status->value));
    }

    public function errorCode(): string
    {
        return 'enrollment_not_active';
    }
}

<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Exception;

use Vakproef\Enrollment\Domain\EnrollmentStatus;
use Vakproef\Shared\Domain\Exception\DomainRuleViolation;
use Vakproef\Shared\Domain\Id;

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

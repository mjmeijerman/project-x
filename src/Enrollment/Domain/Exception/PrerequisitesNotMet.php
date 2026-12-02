<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Exception;

use Vakproef\Shared\Domain\Exception\DomainRuleViolation;
use Vakproef\Shared\Domain\Id;

final class PrerequisitesNotMet extends \RuntimeException implements DomainRuleViolation
{
    public static function for(Id $enrollmentId, Id $lessonId): self
    {
        return new self(sprintf('The prerequisites of lesson %s are not met in enrollment %s.', $lessonId->toString(), $enrollmentId->toString()));
    }

    public function errorCode(): string
    {
        return 'prerequisites_not_met';
    }
}

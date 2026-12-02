<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Domain\Exception;

use Credentia\Shared\Domain\Id;

final class EnrollmentNotFound extends \RuntimeException
{
    public static function withId(Id $enrollmentId): self
    {
        return new self(sprintf('Enrollment %s does not exist.', $enrollmentId->toString()));
    }
}

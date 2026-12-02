<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Domain\Exception;

use Credentia\Shared\Domain\Exception\MissingResource;
use Credentia\Shared\Domain\Id;

final class EnrollmentNotFound extends \RuntimeException implements MissingResource
{
    public static function withId(Id $enrollmentId): self
    {
        return new self(sprintf('Enrollment %s does not exist.', $enrollmentId->toString()));
    }

    public function errorCode(): string
    {
        return 'enrollment_not_found';
    }
}

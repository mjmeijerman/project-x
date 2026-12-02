<?php

declare(strict_types=1);

namespace Credentia\Catalog\Domain\Exception;

use Credentia\Shared\Domain\Exception\MissingResource;
use Credentia\Shared\Domain\Id;

final class CourseNotFound extends \RuntimeException implements MissingResource
{
    public static function withId(Id $courseId): self
    {
        return new self(sprintf('Course %s does not exist.', $courseId->toString()));
    }

    public function errorCode(): string
    {
        return 'course_not_found';
    }
}

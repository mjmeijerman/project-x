<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Exception;

use Vakproef\Shared\Domain\Exception\MissingResource;
use Vakproef\Shared\Domain\Id;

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

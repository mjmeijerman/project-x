<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Exception;

use Vakproef\Shared\Domain\Exception\MissingResource;
use Vakproef\Shared\Domain\Id;

/**
 * Catalog never told this context about a course with that id (PW-09).
 *
 * The projection holds every course Catalog has mentioned - draft, published or
 * archived - so a miss is not "not published yet", it is "no such course". The two used
 * to answer the same 409 and the same state name, which told a caller that an identifier
 * they invented was a course somebody had not published.
 */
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

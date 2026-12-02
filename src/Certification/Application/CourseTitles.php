<?php

declare(strict_types=1);

namespace Vakproef\Certification\Application;

use Vakproef\Shared\Domain\Id;

/**
 * The title this instance last heard for a course, projected from Catalog's events.
 *
 * A null answer is allowed: a certificate is never withheld because a title is missing,
 * the page then prints the number alone.
 */
interface CourseTitles
{
    public function titleFor(Id $courseId): ?string;
}

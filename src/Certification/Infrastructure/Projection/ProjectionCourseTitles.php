<?php

declare(strict_types=1);

namespace Vakproef\Certification\Infrastructure\Projection;

use Vakproef\Certification\Application\CourseTitles;
use Vakproef\Shared\Domain\Id;

final readonly class ProjectionCourseTitles implements CourseTitles
{
    public function titleFor(Id $courseId): ?string
    {
        $record = CourseTitleRecord::query()->find($courseId->toString());

        return $record instanceof CourseTitleRecord ? $record->title : null;
    }
}

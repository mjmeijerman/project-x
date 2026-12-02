<?php

declare(strict_types=1);

namespace Credentia\Certification\Infrastructure\Projection;

use Credentia\Certification\Application\CourseTitles;
use Credentia\Shared\Domain\Id;

final readonly class ProjectionCourseTitles implements CourseTitles
{
    public function titleFor(Id $courseId): ?string
    {
        $record = CourseTitleRecord::query()->find($courseId->toString());

        return $record instanceof CourseTitleRecord ? $record->title : null;
    }
}

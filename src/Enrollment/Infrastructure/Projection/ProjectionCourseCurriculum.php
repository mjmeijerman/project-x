<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Infrastructure\Projection;

use Vakproef\Enrollment\Application\CourseCurriculum;
use Vakproef\Enrollment\Application\PublishedCurriculum;
use Vakproef\Enrollment\Domain\Prerequisite;
use Vakproef\Shared\Domain\Id;

/**
 * The CourseCurriculum port, answered from the projection row.
 *
 * A course that is not in the table, or is there as a draft or as archived, is not
 * enrollable: the handler turns that into a 409 instead of inventing a curriculum.
 */
final readonly class ProjectionCourseCurriculum implements CourseCurriculum
{
    public function knows(Id $courseId): bool
    {
        return CourseCurriculumRecord::query()->whereKey($courseId->toString())->exists();
    }

    public function publishedCourse(Id $courseId): ?PublishedCurriculum
    {
        $record = CourseCurriculumRecord::query()->find($courseId->toString());

        if (! $record instanceof CourseCurriculumRecord) {
            return null;
        }

        if ($record->status !== 'published') {
            return null;
        }

        $lessons = [];

        foreach ($record->lessons as $lesson) {
            $lessons[] = Id::fromString($lesson['lesson_id']);
        }

        $prerequisites = [];

        foreach ($record->prerequisites as $prerequisite) {
            $required = [];

            foreach ($prerequisite['required_lesson_ids'] as $requiredLesson) {
                $required[] = Id::fromString($requiredLesson);
            }

            $prerequisites[] = new Prerequisite(Id::fromString($prerequisite['lesson_id']), $required);
        }

        if ($lessons === []) {
            return null;
        }

        return new PublishedCurriculum($lessons, $prerequisites);
    }
}

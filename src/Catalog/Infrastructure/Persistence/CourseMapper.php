<?php

declare(strict_types=1);

namespace Credentia\Catalog\Infrastructure\Persistence;

use Credentia\Catalog\Domain\Course;
use Credentia\Catalog\Domain\CourseCode;
use Credentia\Catalog\Domain\CourseStatus;
use Credentia\Catalog\Domain\Curriculum;
use Credentia\Catalog\Domain\Lesson;
use Credentia\Catalog\Domain\Prerequisite;
use Credentia\Shared\Domain\Id;

/**
 * Course <-> rows. The only place that knows what the columns look like.
 */
final readonly class CourseMapper
{
    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Course $course): array
    {
        return [
            'id' => $course->id()->toString(),
            'code' => $course->code()->toString(),
            'title' => $course->title(),
            'status' => $course->status()->value,
            'version' => $course->version(),
            'created_at' => $course->createdAt()->format('Y-m-d H:i:s'),
            'published_at' => $course->publishedAt()?->format('Y-m-d H:i:s'),
            'archived_at' => $course->archivedAt()?->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * @param  list<CourseLessonRecord>  $lessons
     * @param  list<CoursePrerequisiteRecord>  $prerequisites
     */
    public function toDomain(CourseRecord $record, array $lessons, array $prerequisites): Course
    {
        $curriculumLessons = [];

        foreach ($lessons as $lesson) {
            $curriculumLessons[] = new Lesson(Id::fromString($lesson->id), $lesson->title, (int) $lesson->position);
        }

        $curriculumPrerequisites = [];
        $requiredByLesson = [];

        foreach ($prerequisites as $prerequisite) {
            $requiredByLesson[$prerequisite->lesson_id][] = Id::fromString($prerequisite->required_lesson_id);
        }

        foreach ($requiredByLesson as $lessonId => $required) {
            $curriculumPrerequisites[] = new Prerequisite(Id::fromString((string) $lessonId), $required);
        }

        return Course::reconstitute(
            Id::fromString($record->id),
            new CourseCode($record->code),
            $record->title,
            CourseStatus::from($record->status),
            Curriculum::of($curriculumLessons, $curriculumPrerequisites),
            (int) $record->version,
            new \DateTimeImmutable($record->created_at),
            $record->published_at === null ? null : new \DateTimeImmutable($record->published_at),
            $record->archived_at === null ? null : new \DateTimeImmutable($record->archived_at),
        );
    }
}

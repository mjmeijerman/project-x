<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Infrastructure\Persistence;

use Vakproef\Catalog\Domain\Content\LessonDetail;
use Vakproef\Catalog\Domain\Content\LessonDetails;
use Vakproef\Shared\Domain\Id;

/**
 * The minutes of a lesson, stored on the lesson's own row so a curriculum and its
 * durations cannot disagree about which lessons exist.
 */
final readonly class EloquentLessonDetails implements LessonDetails
{
    public function put(Id $courseId, Id $lessonId, LessonDetail $detail): void
    {
        CourseLessonRecord::query()
            ->where('course_id', $courseId->toString())
            ->where('id', $lessonId->toString())
            ->update(['minutes' => $detail->minutes()]);
    }

    public function minutes(Id $courseId, Id $lessonId): ?int
    {
        $minutes = CourseLessonRecord::query()
            ->where('course_id', $courseId->toString())
            ->where('id', $lessonId->toString())
            ->value('minutes');

        return $minutes === null ? null : (int) $minutes;
    }
}

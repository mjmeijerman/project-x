<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Infrastructure\Persistence;

use Vakproef\Enrollment\Application\Query\CourseMaterial;
use Vakproef\Enrollment\Application\Query\LessonMaterial;
use Vakproef\Enrollment\Application\Query\ReadCourseMaterial;
use Vakproef\Shared\Domain\Id;

/**
 * What a learner reads, in their language, out of the content projection.
 *
 * Falling back to Dutch is the last resort and not a translation strategy: publishing
 * refuses a course whose required text is missing, so a visible fallback means a draft or
 * a projection that has not caught up yet.
 */
final readonly class ProjectionCourseContent implements ReadCourseMaterial
{
    public function course(Id $courseId, string $curriculumTitle, array $curriculum, string $locale): CourseMaterial
    {
        $course = CourseContentRecord::query()->find($courseId->toString());

        $titles = [];

        foreach (LessonContentRecord::query()->where('course_id', $courseId->toString())->get() as $row) {
            /** @var LessonContentRecord $row */
            $titles[$row->lesson_id] = $row;
        }

        $lessons = [];

        foreach ($curriculum as $lessonId => $carriedTitle) {
            $row = $titles[$lessonId] ?? null;
            $title = self::pick($row?->title, $locale);

            $lessons[] = new LessonMaterial(
                $lessonId,
                $title !== '' ? $title : ($carriedTitle !== '' ? $carriedTitle : __('enrollment.lesson_fallback', ['position' => count($lessons) + 1])),
                $row?->minutes === null ? null : (int) $row->minutes,
                self::pick($row?->body, $locale),
                self::lines($row?->objectives, $locale),
                self::lines($row?->done_when, $locale),
            );
        }

        return new CourseMaterial(
            $courseId->toString(),
            self::pick($course?->title, $locale) ?: ($curriculumTitle !== '' ? $curriculumTitle : __('enrollment.course_fallback')),
            self::pick($course?->summary, $locale),
            $lessons,
        );
    }

    /**
     * @param  array<string, string>|null  $translations
     */
    private static function pick(?array $translations, string $locale): string
    {
        if ($translations === null) {
            return '';
        }

        return $translations[$locale] ?? $translations['nl'] ?? '';
    }

    /**
     * The checklists are stored as one markdown value per locale, one item per line.
     *
     * @param  array<string, string>|null  $translations
     * @return list<string>
     */
    private static function lines(?array $translations, string $locale): array
    {
        $text = self::pick($translations, $locale);

        if (trim($text) === '') {
            return [];
        }

        $lines = [];

        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $cleaned = trim(preg_replace('/^[-*]\s+|^\[[ x]\]\s*/i', '', $line) ?? '');

            if ($cleaned !== '') {
                $lines[] = $cleaned;
            }
        }

        return $lines;
    }
}

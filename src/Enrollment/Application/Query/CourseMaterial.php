<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Query;

/**
 * A course's readable content in one language, with the lessons in curriculum order.
 *
 * A lesson whose body never arrived keeps its place and renders with what is known: the
 * list a trainee sees never shrinks because a projection lagged.
 */
final readonly class CourseMaterial
{
    /**
     * @param  list<LessonMaterial>  $lessons
     */
    public function __construct(
        public string $courseId,
        public string $title,
        public string $summary,
        public array $lessons,
    ) {}

    public function lesson(string $lessonId): ?LessonMaterial
    {
        foreach ($this->lessons as $lesson) {
            if ($lesson->lessonId === $lessonId) {
                return $lesson;
            }
        }

        return null;
    }
}

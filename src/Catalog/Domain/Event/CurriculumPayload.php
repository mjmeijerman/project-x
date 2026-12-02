<?php

declare(strict_types=1);

namespace Credentia\Catalog\Domain\Event;

use Credentia\Catalog\Domain\Curriculum;

/**
 * The curriculum, written the way an event carries it: primitives only, so a
 * consumer needs no callback into Catalog and no shared class.
 */
final class CurriculumPayload
{
    /**
     * @return list<array{lesson_id: string, title: string, position: int}>
     */
    public static function lessons(Curriculum $curriculum): array
    {
        $lessons = [];

        foreach ($curriculum->lessons() as $lesson) {
            $lessons[] = [
                'lesson_id' => $lesson->id()->toString(),
                'title' => $lesson->title(),
                'position' => $lesson->position(),
            ];
        }

        return $lessons;
    }

    /**
     * @return list<array{lesson_id: string, required_lesson_ids: list<string>}>
     */
    public static function prerequisites(Curriculum $curriculum): array
    {
        $prerequisites = [];

        foreach ($curriculum->prerequisites() as $prerequisite) {
            $required = [];

            foreach ($prerequisite->requiredLessons() as $requiredLesson) {
                $required[] = $requiredLesson->toString();
            }

            $prerequisites[] = [
                'lesson_id' => $prerequisite->lessonId()->toString(),
                'required_lesson_ids' => $required,
            ];
        }

        return $prerequisites;
    }
}

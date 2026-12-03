<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain;

/**
 * The order rule of a course, in one place: a lesson opens when every lesson before it in
 * the curriculum is done.
 *
 * Both callers share it. The aggregate asks it to refuse a write ("Rond eerst les X af"),
 * and the course page asks it to render (readable, or closed and naming the lesson that
 * is holding it up). Two implementations would drift: the button would be grey on a page
 * whose write is allowed, or the other way round, and a learner would read a rule the
 * server does not have.
 *
 * Pure SPL on purpose - a string in, a string out - so the aggregate can pass `Id`s it has
 * stringified and the read projection can pass the ids it read from a row.
 */
final readonly class LessonSequence
{
    /**
     * @param  list<string>  $curriculum  lesson ids in the course's own order
     * @param  list<string>  $completed  lesson ids that are done
     * @param  array<string, string>  $titles  lesson id => title, for the lesson a refusal names
     * @return list<LessonAccess> one per lesson, in the same order
     */
    public static function access(array $curriculum, array $completed, array $titles = []): array
    {
        $open = self::firstOpen($curriculum, $completed, $titles);
        $access = [];

        foreach ($curriculum as $position => $lessonId) {
            $access[] = match (true) {
                in_array($lessonId, $completed, true) => LessonAccess::completed($lessonId),
                $open === null || $position <= $open['position'] => LessonAccess::open($lessonId),
                default => LessonAccess::waiting($lessonId, $open['lesson'], $open['position'] + 1, $open['id']),
            };
        }

        return $access;
    }

    /**
     * The access of one lesson, or null when the course does not contain it.
     *
     * @param  list<string>  $curriculum
     * @param  list<string>  $completed
     * @param  array<string, string>  $titles
     */
    public static function forLesson(array $curriculum, array $completed, string $lessonId, array $titles = []): ?LessonAccess
    {
        $position = array_search($lessonId, $curriculum, true);

        if ($position === false) {
            return null;
        }

        return self::access($curriculum, $completed, $titles)[$position];
    }

    /**
     * The first lesson that is not done, with the name a refusal uses for it.
     *
     * @param  list<string>  $curriculum
     * @param  list<string>  $completed
     * @param  array<string, string>  $titles
     * @return array{position: int, lesson: string, id: string}|null
     */
    private static function firstOpen(array $curriculum, array $completed, array $titles = []): ?array
    {
        foreach ($curriculum as $position => $lessonId) {
            if (! in_array($lessonId, $completed, true)) {
                return ['position' => $position, 'lesson' => self::name($titles, $lessonId, $position), 'id' => $lessonId];
            }
        }

        return null;
    }

    /**
     * The title the curriculum gave this lesson, or its position when the enrollment was
     * stored before titles travelled with it: a sentence always names something.
     *
     * @param  array<string, string>  $titles
     */
    private static function name(array $titles, string $lessonId, int $position): string
    {
        $title = trim($titles[$lessonId] ?? '');

        return $title !== '' ? $title : (string) ($position + 1);
    }
}

<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain;

/**
 * What a learner may do with one lesson of a course, as the course's rule sees it.
 *
 * The page does not decide this: it formats it. A view that compares an index with "the
 * lesson somebody is on" is a second copy of the rule, and the day the page shows one
 * lesson at a time with a pressable index, that copy is wrong in a different place.
 *
 * Three states only, because three is what a lesson can be: done, open, or waiting on one
 * that is not done yet. `waitingFor` is the title of that lesson, or its position when the
 * enrollment was stored before titles travelled with it, so a refusal always names
 * something a person can act on; `waitingForPosition` is where that lesson sits and
 * `waitingForLessonId` which lesson it is, for a page that numbers its lessons and shows
 * its own, translated title. Two callers format the same fact differently - a refusal says
 * "Rond eerst les Reanimatie af", a card says "Wacht op les 1. Reanimatie" - and neither
 * has to recompute which lesson it is.
 */
final readonly class LessonAccess
{
    private function __construct(
        public string $lessonId,
        public bool $completed,
        public bool $open,
        public ?string $waitingFor,
        public ?int $waitingForPosition,
        public ?string $waitingForLessonId,
    ) {}

    public static function completed(string $lessonId): self
    {
        return new self($lessonId, true, true, null, null, null);
    }

    public static function open(string $lessonId): self
    {
        return new self($lessonId, false, true, null, null, null);
    }

    public static function waiting(string $lessonId, string $waitingFor, int $waitingForPosition, string $waitingForLessonId): self
    {
        return new self($lessonId, false, false, $waitingFor, $waitingForPosition, $waitingForLessonId);
    }

    /** The lesson somebody is on: open, not done, and the first of its kind. */
    public function isCurrent(): bool
    {
        return $this->open && ! $this->completed;
    }

    public function isLocked(): bool
    {
        return ! $this->open;
    }
}

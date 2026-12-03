<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Content;

use Vakproef\Catalog\Domain\Exception\InvalidLessonMinutes;

/**
 * How long a lesson takes, in minutes, as course data.
 *
 * A trainee deciding whether to start now needs the number, and a course that claims 45
 * minutes for every module is a course nobody plans around.
 */
final readonly class LessonDetail
{
    private function __construct(private int $minutes) {}

    public static function ofMinutes(int $minutes): self
    {
        if ($minutes < 1 || $minutes > 600) {
            throw InvalidLessonMinutes::because($minutes);
        }

        return new self($minutes);
    }

    public function minutes(): int
    {
        return $this->minutes;
    }
}

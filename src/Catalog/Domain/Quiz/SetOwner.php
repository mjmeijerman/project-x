<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Quiz;

use Vakproef\Catalog\Domain\Exception\InvalidQuestion;
use Vakproef\Shared\Domain\Id;

/**
 * What a question set belongs to: one lesson, or the course as its final exam.
 *
 * One mechanism for both levels - the owner is the only difference between a quiz and
 * an exam, and everything that grades, stores and translates a set treats them alike.
 */
final readonly class SetOwner
{
    public const LESSON = 'lesson';

    public const COURSE = 'course';

    private function __construct(
        private string $type,
        private Id $id,
    ) {}

    public static function of(string $type, Id $id): self
    {
        if (! in_array($type, [self::LESSON, self::COURSE], true)) {
            throw InvalidQuestion::because(sprintf('A question set belongs to a lesson or to a course, not to "%s".', $type));
        }

        return new self($type, $id);
    }

    public static function lesson(Id $lessonId): self
    {
        return new self(self::LESSON, $lessonId);
    }

    public static function exam(Id $courseId): self
    {
        return new self(self::COURSE, $courseId);
    }

    public function type(): string
    {
        return $this->type;
    }

    public function id(): Id
    {
        return $this->id;
    }

    public function isExam(): bool
    {
        return $this->type === self::COURSE;
    }

    public function is(SetOwner $other): bool
    {
        return $this->type === $other->type && $this->id->equals($other->id);
    }
}

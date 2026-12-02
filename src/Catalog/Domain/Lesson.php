<?php

declare(strict_types=1);

namespace Credentia\Catalog\Domain;

use Credentia\Catalog\Domain\Exception\InvalidCurriculum;
use Credentia\Catalog\Domain\Exception\InvalidLessonTitle;
use Credentia\Shared\Domain\Id;

/**
 * One lesson in a course, at a position the curriculum keeps contiguous.
 *
 * Value object: renaming returns a new lesson and keeps the identity.
 */
final readonly class Lesson
{
    private string $title;

    public function __construct(
        private Id $id,
        string $title,
        private int $position,
    ) {
        $title = trim($title);

        if ($title === '') {
            throw InvalidLessonTitle::becauseEmpty();
        }

        if ($position < 1) {
            throw InvalidCurriculum::because('A lesson position starts at 1.');
        }

        $this->title = $title;
    }

    public function id(): Id
    {
        return $this->id;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function position(): int
    {
        return $this->position;
    }

    public function is(Id $lessonId): bool
    {
        return $this->id->equals($lessonId);
    }

    public function renamed(string $title): self
    {
        return new self($this->id, $title, $this->position);
    }

    public function movedTo(int $position): self
    {
        return new self($this->id, $this->title, $position);
    }
}

<?php

declare(strict_types=1);

namespace Credentia\Catalog\Domain;

use Credentia\Catalog\Domain\Exception\InvalidPrerequisite;
use Credentia\Shared\Domain\Id;

/**
 * The lessons that have to be complete before one lesson may start.
 */
final readonly class Prerequisite
{
    /** @var list<Id> */
    private array $requiredLessons;

    /**
     * @param  list<Id>  $requiredLessons
     */
    public function __construct(
        private Id $lessonId,
        array $requiredLessons,
    ) {
        if ($requiredLessons === []) {
            throw InvalidPrerequisite::because('A prerequisite needs at least one required lesson.');
        }

        foreach ($requiredLessons as $requiredLesson) {
            if ($requiredLesson->equals($lessonId)) {
                throw InvalidPrerequisite::because('A lesson cannot be its own prerequisite.');
            }
        }

        $this->requiredLessons = array_values($requiredLessons);
    }

    public function lessonId(): Id
    {
        return $this->lessonId;
    }

    /**
     * @return list<Id>
     */
    public function requiredLessons(): array
    {
        return $this->requiredLessons;
    }

    public function isFor(Id $lessonId): bool
    {
        return $this->lessonId->equals($lessonId);
    }

    public function requires(Id $lessonId): bool
    {
        foreach ($this->requiredLessons as $requiredLesson) {
            if ($requiredLesson->equals($lessonId)) {
                return true;
            }
        }

        return false;
    }

    public function withRequired(Id $lessonId): self
    {
        return new self($this->lessonId, [...$this->requiredLessons, $lessonId]);
    }
}

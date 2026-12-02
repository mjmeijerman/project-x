<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Domain;

use Credentia\Shared\Domain\Id;

/**
 * A lesson that may only be completed once a set of other lessons is complete.
 *
 * The rule travels with the enrollment, so completing a lesson needs no lookup in
 * another context mid-write.
 */
final readonly class Prerequisite
{
    /**
     * @param  list<Id>  $requiredLessons
     */
    public function __construct(
        private Id $lessonId,
        private array $requiredLessons,
    ) {}

    public static function none(Id $lessonId): self
    {
        return new self($lessonId, []);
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

    public function appliesTo(Id $lessonId): bool
    {
        return $this->lessonId->equals($lessonId);
    }

    /**
     * @param  list<Id>  $completedLessons
     */
    public function isSatisfiedBy(array $completedLessons): bool
    {
        foreach ($this->requiredLessons as $required) {
            $satisfied = false;

            foreach ($completedLessons as $completed) {
                if ($completed->equals($required)) {
                    $satisfied = true;

                    break;
                }
            }

            if (! $satisfied) {
                return false;
            }
        }

        return true;
    }
}

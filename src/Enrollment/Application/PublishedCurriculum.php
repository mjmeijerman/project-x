<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Application;

use Credentia\Enrollment\Domain\Prerequisite;
use Credentia\Shared\Domain\Id;

/**
 * What an enrollment needs from a course: its ordered lessons and the rules
 * between them. Built from the projection, so no Eloquent model reaches the domain.
 */
final readonly class PublishedCurriculum
{
    /**
     * @param  list<Id>  $lessons
     * @param  list<Prerequisite>  $prerequisites
     */
    public function __construct(
        public array $lessons,
        public array $prerequisites,
    ) {}

    public function isEmpty(): bool
    {
        return $this->lessons === [];
    }
}

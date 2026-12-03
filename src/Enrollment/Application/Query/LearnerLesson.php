<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Query;

final readonly class LearnerLesson
{
    public function __construct(
        public string $lessonId,
        public string $title,
        public int $position,
        public bool $completed,
    ) {}
}

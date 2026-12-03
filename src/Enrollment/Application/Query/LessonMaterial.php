<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Query;

/**
 * One lesson as the page renders it: a title, how long it takes, a body in the reader's
 * language, and the checklists the author wrote.
 */
final readonly class LessonMaterial
{
    /**
     * @param  list<string>  $objectives
     * @param  list<string>  $doneWhen
     */
    public function __construct(
        public string $lessonId,
        public string $title,
        public ?int $minutes,
        public string $body,
        public array $objectives,
        public array $doneWhen,
    ) {}
}

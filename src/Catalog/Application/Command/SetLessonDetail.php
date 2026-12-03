<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Application\Command;

use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Id;

/**
 * Dispatched by the listener on LessonDetailRequested, and by nothing else.
 */
final readonly class SetLessonDetail implements Command
{
    public function __construct(
        public Id $courseId,
        public Id $lessonId,
        public int $minutes,
    ) {}

    public function commandName(): string
    {
        return 'catalog.set_lesson_detail';
    }
}

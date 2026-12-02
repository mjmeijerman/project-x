<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Application\Command;

use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Id;

/**
 * Dispatched by the listener on LessonAdditionRequested, and by nothing else.
 */
final readonly class AddLesson implements Command
{
    public function __construct(
        public Id $courseId,
        public Id $lessonId,
        public string $title,
    ) {}

    public function commandName(): string
    {
        return 'catalog.add_lesson';
    }
}

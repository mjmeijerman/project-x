<?php

declare(strict_types=1);

namespace Credentia\Catalog\Application\Command;

use Credentia\Shared\Domain\Command\Command;
use Credentia\Shared\Domain\Id;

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

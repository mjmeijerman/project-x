<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Application\Command;

use Credentia\Shared\Domain\Command\Command;
use Credentia\Shared\Domain\Id;

/**
 * Dispatched by the listener on LessonCompletionRequested, and by nothing else.
 */
final readonly class CompleteLesson implements Command
{
    public function __construct(
        public Id $enrollmentId,
        public Id $lessonId,
    ) {}

    public function commandName(): string
    {
        return 'enrollment.complete_lesson';
    }
}

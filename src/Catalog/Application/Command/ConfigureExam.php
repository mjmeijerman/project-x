<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Application\Command;

use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Id;

/**
 * Dispatched by the listener on ExamConfiguredRequested, and by nothing else.
 */
final readonly class ConfigureExam implements Command
{
    public function __construct(
        public Id $courseId,
        public int $passMark,
    ) {}

    public function commandName(): string
    {
        return 'catalog.configure_exam';
    }
}

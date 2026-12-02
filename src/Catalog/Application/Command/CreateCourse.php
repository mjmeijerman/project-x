<?php

declare(strict_types=1);

namespace Credentia\Catalog\Application\Command;

use Credentia\Shared\Domain\Command\Command;
use Credentia\Shared\Domain\Id;

/**
 * Dispatched by the listener on CourseCreationRequested, and by nothing else.
 */
final readonly class CreateCourse implements Command
{
    public function __construct(
        public Id $courseId,
        public string $code,
        public string $title,
        public \DateTimeImmutable $requestedAt,
    ) {}

    public function commandName(): string
    {
        return 'catalog.create_course';
    }
}

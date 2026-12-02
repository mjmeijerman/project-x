<?php

declare(strict_types=1);

namespace Credentia\Catalog\Application\Command;

use Credentia\Shared\Domain\Command\Command;
use Credentia\Shared\Domain\Id;

/**
 * Dispatched by the listener on CourseArchivalRequested, and by nothing else.
 */
final readonly class ArchiveCourse implements Command
{
    public function __construct(public Id $courseId) {}

    public function commandName(): string
    {
        return 'catalog.archive_course';
    }
}

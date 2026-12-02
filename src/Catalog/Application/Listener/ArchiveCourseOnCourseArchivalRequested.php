<?php

declare(strict_types=1);

namespace Credentia\Catalog\Application\Listener;

use Credentia\Catalog\Application\Command\ArchiveCourse;
use Credentia\Catalog\Domain\Event\CourseArchivalRequested;
use Credentia\Shared\Application\CommandBus;

final readonly class ArchiveCourseOnCourseArchivalRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(CourseArchivalRequested $event): void
    {
        $this->commands->dispatch(new ArchiveCourse($event->courseId()));
    }
}

<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Application\Listener;

use Vakproef\Catalog\Application\Command\ArchiveCourse;
use Vakproef\Catalog\Domain\Event\CourseArchivalRequested;
use Vakproef\Shared\Application\CommandBus;

final readonly class ArchiveCourseOnCourseArchivalRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(CourseArchivalRequested $event): void
    {
        $this->commands->dispatch(new ArchiveCourse($event->courseId()));
    }
}

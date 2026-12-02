<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Application\Listener;

use Vakproef\Catalog\Application\Command\PublishCourse;
use Vakproef\Catalog\Domain\Event\CoursePublicationRequested;
use Vakproef\Shared\Application\CommandBus;

final readonly class PublishCourseOnCoursePublicationRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(CoursePublicationRequested $event): void
    {
        $this->commands->dispatch(new PublishCourse($event->courseId()));
    }
}

<?php

declare(strict_types=1);

namespace Credentia\Catalog\Application\Listener;

use Credentia\Catalog\Application\Command\PublishCourse;
use Credentia\Catalog\Domain\Event\CoursePublicationRequested;
use Credentia\Shared\Application\CommandBus;

final readonly class PublishCourseOnCoursePublicationRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(CoursePublicationRequested $event): void
    {
        $this->commands->dispatch(new PublishCourse($event->courseId()));
    }
}

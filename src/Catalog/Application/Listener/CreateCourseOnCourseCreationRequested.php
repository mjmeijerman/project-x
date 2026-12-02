<?php

declare(strict_types=1);

namespace Credentia\Catalog\Application\Listener;

use Credentia\Catalog\Application\Command\CreateCourse;
use Credentia\Catalog\Domain\Event\CourseCreationRequested;
use Credentia\Shared\Application\CommandBus;

/**
 * The translation layer: an intent in, one command out.
 */
final readonly class CreateCourseOnCourseCreationRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(CourseCreationRequested $event): void
    {
        $this->commands->dispatch(new CreateCourse(
            $event->courseId(),
            $event->code(),
            $event->title(),
            $event->occurredAt(),
        ));
    }
}

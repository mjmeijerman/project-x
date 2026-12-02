<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Application\Command;

use Vakproef\Catalog\Domain\Course;
use Vakproef\Catalog\Domain\CourseCode;
use Vakproef\Catalog\Domain\CourseRepository;
use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Event\DomainEvent;

/**
 * Creates the course as a draft and records CourseDrafted.
 *
 * All-or-nothing: the course row and its outbox message share one transaction on
 * the catalog connection. The fact event is dispatched after the commit.
 */
final readonly class CreateCourseHandler implements CommandHandler
{
    public function __construct(
        private CourseRepository $courses,
        private Outbox $outbox,
        private TransactionManager $transactions,
        private EventDispatcher $events,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof CreateCourse) {
            throw UnexpectedCommand::for(CreateCourse::class, $command::class);
        }

        /** @var list<DomainEvent> $events */
        $events = $this->transactions->transactional(function () use ($command): array {
            $course = Course::draft(
                $command->courseId,
                new CourseCode($command->code),
                $command->title,
                $command->requestedAt,
            );

            $this->courses->save($course);

            $events = $course->pullEvents();

            foreach ($events as $event) {
                $this->outbox->record($event);
            }

            return $events;
        });

        foreach ($events as $event) {
            $this->events->dispatch($event);
        }
    }
}

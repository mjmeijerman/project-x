<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Application\Command;

use Vakproef\Catalog\Domain\CourseRepository;
use Vakproef\Catalog\Domain\Exception\CourseNotFound;
use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Event\DomainEvent;

/**
 * Publishes the course; from here on Enrollment may enrol learners in it.
 *
 * All-or-nothing: the course row and its outbox messages share one transaction on
 * the catalog connection. The fact events are dispatched after the commit.
 */
final readonly class PublishCourseHandler implements CommandHandler
{
    public function __construct(
        private CourseRepository $courses,
        private Outbox $outbox,
        private TransactionManager $transactions,
        private EventDispatcher $events,
        private Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof PublishCourse) {
            throw UnexpectedCommand::for(PublishCourse::class, $command::class);
        }

        /** @var list<DomainEvent> $events */
        $events = $this->transactions->transactional(function () use ($command): array {
            $course = $this->courses->get($command->courseId);

            if ($course === null) {
                throw CourseNotFound::withId($command->courseId);
            }

            $course->publish($this->clock->now());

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

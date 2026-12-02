<?php

declare(strict_types=1);

namespace Credentia\Catalog\Application\Command;

use Credentia\Catalog\Domain\Course;
use Credentia\Catalog\Domain\CourseCode;
use Credentia\Catalog\Domain\CourseRepository;
use Credentia\Shared\Application\CommandHandler;
use Credentia\Shared\Application\EventDispatcher;
use Credentia\Shared\Application\Exception\UnexpectedCommand;
use Credentia\Shared\Application\Outbox;
use Credentia\Shared\Application\TransactionManager;
use Credentia\Shared\Domain\Command\Command;
use Credentia\Shared\Domain\Event\DomainEvent;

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

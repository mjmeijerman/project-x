<?php

declare(strict_types=1);

namespace Credentia\Catalog\Application\Command;

use Credentia\Catalog\Domain\CourseRepository;
use Credentia\Catalog\Domain\Exception\CourseNotFound;
use Credentia\Shared\Application\CommandHandler;
use Credentia\Shared\Application\EventDispatcher;
use Credentia\Shared\Application\Exception\UnexpectedCommand;
use Credentia\Shared\Application\Outbox;
use Credentia\Shared\Application\TransactionManager;
use Credentia\Shared\Domain\Clock;
use Credentia\Shared\Domain\Command\Command;
use Credentia\Shared\Domain\Event\DomainEvent;

/**
 * Adds one lesson to the curriculum; the fact event carries the whole curriculum.
 *
 * All-or-nothing: the course row and its outbox messages share one transaction on
 * the catalog connection. The fact events are dispatched after the commit.
 */
final readonly class AddLessonHandler implements CommandHandler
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
        if (! $command instanceof AddLesson) {
            throw UnexpectedCommand::for(AddLesson::class, $command::class);
        }

        /** @var list<DomainEvent> $events */
        $events = $this->transactions->transactional(function () use ($command): array {
            $course = $this->courses->get($command->courseId);

            if ($course === null) {
                throw CourseNotFound::withId($command->courseId);
            }

            $course->addLesson($command->lessonId, $command->title, $this->clock->now());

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

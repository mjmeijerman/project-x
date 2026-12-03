<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Application\Command;

use Vakproef\Catalog\Domain\CourseRepository;
use Vakproef\Catalog\Domain\Exception\CourseNotFound;
use Vakproef\Catalog\Domain\Quiz\PassMark;
use Vakproef\Catalog\Domain\Quiz\QuestionSet;
use Vakproef\Catalog\Domain\Quiz\QuestionSetRepository;
use Vakproef\Catalog\Domain\Quiz\SetOwner;
use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Sets the pass mark of a course's final exam - course data, not a constant: one instance
 * may ask 70% and another 80%, and the score that decides is compared to this number.
 */
final readonly class ConfigureExamHandler implements CommandHandler
{
    public function __construct(
        private CourseRepository $courses,
        private QuestionSetRepository $sets,
        private Outbox $outbox,
        private TransactionManager $transactions,
        private EventDispatcher $events,
        private Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof ConfigureExam) {
            throw UnexpectedCommand::for(ConfigureExam::class, $command::class);
        }

        /** @var list<DomainEvent> $events */
        $events = $this->transactions->transactional(function () use ($command): array {
            $course = $this->courses->get($command->courseId);

            if ($course === null) {
                throw CourseNotFound::withId($command->courseId);
            }

            $owner = SetOwner::exam($course->id());

            $set = $this->sets->get($owner) ?? QuestionSet::open(Id::generate(), $course->id(), $owner);

            $set->setPassMark(PassMark::ofPercent($command->passMark), $this->clock->now());

            $this->sets->save($set);

            $events = $set->pullEvents();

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

<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Application\Command;

use Vakproef\Catalog\Domain\CourseRepository;
use Vakproef\Catalog\Domain\Exception\CourseNotFound;
use Vakproef\Catalog\Domain\Exception\QuestionSetNotFound;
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

/**
 * Takes one question out of a set, and tells everyone who stores the set about it.
 *
 * The row and the fact share one transaction, so a projection can never see a question
 * the test no longer asks.
 */
final readonly class RemoveQuestionHandler implements CommandHandler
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
        if (! $command instanceof RemoveQuestion) {
            throw UnexpectedCommand::for(RemoveQuestion::class, $command::class);
        }

        /** @var list<DomainEvent> $events */
        $events = $this->transactions->transactional(function () use ($command): array {
            if ($this->courses->get($command->courseId) === null) {
                throw CourseNotFound::withId($command->courseId);
            }

            $owner = SetOwner::of($command->ownerType, $command->ownerId);

            $set = $this->sets->get($owner);

            if ($set === null) {
                throw QuestionSetNotFound::for($owner->type(), $owner->id()->toString());
            }

            $set->remove($command->questionId, $this->clock->now());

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

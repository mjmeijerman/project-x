<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Command;

use Vakproef\Enrollment\Domain\ChecklistRepository;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Enrollment\Domain\Exception\EnrollmentNotFound;
use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Event\DomainEvent;

/**
 * One checkbox, one command, one transaction of its own.
 *
 * The enrollment is asked first, because "may this learner work on this lesson" is the
 * aggregate's rule and not this handler's guess: a locked lesson is refused with the
 * sentence the lesson page uses, before a single row is written. Then the checklist sets
 * the item to the state that was submitted and records a fact only when it changed, which
 * is what makes a replayed request harmless.
 */
final readonly class ToggleChecklistItemHandler implements CommandHandler
{
    public function __construct(
        private EnrollmentRepository $enrollments,
        private ChecklistRepository $checklists,
        private Outbox $outbox,
        private TransactionManager $transactions,
        private EventDispatcher $events,
        private Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof ToggleChecklistItem) {
            throw UnexpectedCommand::for(ToggleChecklistItem::class, $command::class);
        }

        /** @var list<DomainEvent> $events */
        $events = $this->transactions->transactional(function () use ($command): array {
            $enrollment = $this->enrollments->get($command->enrollmentId);

            if ($enrollment === null) {
                throw EnrollmentNotFound::withId($command->enrollmentId);
            }

            $enrollment->assertLessonIsOpen($command->lessonId);

            $checklist = $this->checklists->get($command->enrollmentId, $command->lessonId);
            $checklist->set($command->itemKey, $command->checked, $this->clock->now());
            $this->checklists->save($checklist);

            $events = $checklist->pullEvents();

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

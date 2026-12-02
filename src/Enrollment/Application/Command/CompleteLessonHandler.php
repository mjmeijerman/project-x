<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Application\Command;

use Credentia\Enrollment\Domain\EnrollmentRepository;
use Credentia\Enrollment\Domain\Exception\EnrollmentNotFound;
use Credentia\Shared\Application\CommandHandler;
use Credentia\Shared\Application\EventDispatcher;
use Credentia\Shared\Application\Exception\UnexpectedCommand;
use Credentia\Shared\Application\Outbox;
use Credentia\Shared\Application\TransactionManager;
use Credentia\Shared\Domain\Clock;
use Credentia\Shared\Domain\Command\Command;
use Credentia\Shared\Domain\Event\DomainEvent;

final readonly class CompleteLessonHandler implements CommandHandler
{
    public function __construct(
        private EnrollmentRepository $enrollments,
        private Outbox $outbox,
        private TransactionManager $transactions,
        private EventDispatcher $events,
        private Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof CompleteLesson) {
            throw UnexpectedCommand::for(CompleteLesson::class, $command::class);
        }

        /** @var list<DomainEvent> $events */
        $events = $this->transactions->transactional(function () use ($command): array {
            $enrollment = $this->enrollments->get($command->enrollmentId);

            if ($enrollment === null) {
                throw EnrollmentNotFound::withId($command->enrollmentId);
            }

            $enrollment->completeLesson($command->lessonId, $this->clock->now());

            $this->enrollments->save($enrollment);

            $events = $enrollment->pullEvents();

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

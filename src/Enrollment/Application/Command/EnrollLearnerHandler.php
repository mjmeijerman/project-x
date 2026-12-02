<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Application\Command;

use Credentia\Enrollment\Domain\Enrollment;
use Credentia\Enrollment\Domain\EnrollmentRepository;
use Credentia\Shared\Application\CommandHandler;
use Credentia\Shared\Application\EventDispatcher;
use Credentia\Shared\Application\Exception\UnexpectedCommand;
use Credentia\Shared\Application\Outbox;
use Credentia\Shared\Application\TransactionManager;
use Credentia\Shared\Domain\Command\Command;
use Credentia\Shared\Domain\Event\DomainEvent;

/**
 * All-or-nothing: the enrollment row and its outbox messages share one transaction,
 * so a rollback can never leave a message about an enrollment that was not stored.
 *
 * The fact events are dispatched after the commit: in-request listeners run inside
 * the HTTP response, and the outbox rows wait for the relay.
 */
final readonly class EnrollLearnerHandler implements CommandHandler
{
    public function __construct(
        private EnrollmentRepository $enrollments,
        private Outbox $outbox,
        private TransactionManager $transactions,
        private EventDispatcher $events,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof EnrollLearner) {
            throw UnexpectedCommand::for(EnrollLearner::class, $command::class);
        }

        /** @var list<DomainEvent> $events */
        $events = $this->transactions->transactional(function () use ($command): array {
            $enrollment = Enrollment::enroll(
                $command->enrollmentId,
                $command->learnerId,
                $command->courseId,
                $command->curriculum,
                $command->prerequisites,
                $command->requestedAt,
            );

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

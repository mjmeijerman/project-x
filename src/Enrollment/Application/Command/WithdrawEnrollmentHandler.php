<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Command;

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
 * All-or-nothing: the status and the fact that says why share one transaction.
 *
 * The fact goes to the outbox like every other one, so a withdrawal is visible on the
 * panel's outbox page and a context that later cares about a freed seat can listen for
 * it without this command growing a second responsibility.
 */
final readonly class WithdrawEnrollmentHandler implements CommandHandler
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
        if (! $command instanceof WithdrawEnrollment) {
            throw UnexpectedCommand::for(WithdrawEnrollment::class, $command::class);
        }

        /** @var list<DomainEvent> $events */
        $events = $this->transactions->transactional(function () use ($command): array {
            $enrollment = $this->enrollments->get($command->enrollmentId);

            if ($enrollment === null) {
                throw EnrollmentNotFound::withId($command->enrollmentId);
            }

            $enrollment->withdraw($this->clock->now());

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

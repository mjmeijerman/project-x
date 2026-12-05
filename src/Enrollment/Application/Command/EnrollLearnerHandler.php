<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Command;

use Vakproef\Enrollment\Application\CourseCurriculum;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Enrollment\Domain\Exception\AlreadyEnrolled;
use Vakproef\Enrollment\Domain\Exception\CourseNotPublished;
use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Event\DomainEvent;

/**
 * All-or-nothing: the enrollment row and its outbox messages share one transaction,
 * so a rollback can never leave a message about an enrollment that was not stored.
 *
 * The curriculum comes from the projection this context owns, filled by Catalog's
 * events. No published course there, no enrollment: that is the 409 the caller sees.
 * (The projection is filled only on published courses, so "not in the projection"
 * and "not published" are the same answer by construction.)
 *
 * The fact events are dispatched after the commit: in-request listeners run inside
 * the HTTP response, and the outbox rows wait for the relay.
 */
final readonly class EnrollLearnerHandler implements CommandHandler
{
    public function __construct(
        private EnrollmentRepository $enrollments,
        private CourseCurriculum $curricula,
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
            $curriculum = $this->curricula->publishedCourse($command->courseId);

            if ($curriculum === null) {
                throw CourseNotPublished::for($command->courseId);
            }

            // One seat per learner per course (PW-01): the API used to accept the same
            // enrollment as often as it was called, and the learner's own list printed the
            // course once per call. Asked here, and again by the unique index, because this
            // question and the write it guards are not one step.
            if ($this->enrollments->hasActive($command->learnerId, $command->courseId)) {
                throw AlreadyEnrolled::for($command->learnerId, $command->courseId);
            }

            $enrollment = Enrollment::enroll(
                $command->enrollmentId,
                $command->learnerId,
                $command->learnerName,
                $command->courseId,
                $curriculum->lessons,
                $curriculum->prerequisites,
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

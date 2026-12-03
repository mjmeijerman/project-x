<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Listener;

use Vakproef\Enrollment\Application\Command\EnrollLearner;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Enrollment\Domain\LearnerName;
use Vakproef\Shared\Application\CommandBus;
use Vakproef\Shared\Domain\Event\RehydratedEvent;
use Vakproef\Shared\Domain\Id;

/**
 * A reserved seat becomes an enrollment.
 *
 * The trainee context reserved the enrollment id before it mailed the link, which is
 * what makes this safe to deliver twice: the second delivery finds the enrollment it
 * already made and does nothing. Listening to the relay's message and not to Trainee's
 * event class keeps the one-way door: the outbox, never a call across contexts.
 */
final readonly class EnrollLearnerOnTraineeInvited
{
    public function __construct(
        private CommandBus $commands,
        private EnrollmentRepository $enrollments,
    ) {}

    public function handle(RehydratedEvent $event): void
    {
        // Two facts, one meaning for this context: somebody gets a seat. A first
        // invitation and a course handed to an existing account differ on the trainee
        // side only, and carrying both here is what keeps the seat in one place.
        if (! in_array($event->eventName(), ['trainee.trainee_invited', 'trainee.seat_granted'], true)) {
            return;
        }

        $payload = $event->payload();

        $enrollmentId = self::text($payload, 'enrollment_id');
        $courseId = self::text($payload, 'course_id');

        if ($enrollmentId === null || $courseId === null) {
            // An invitation without a course is a trainee account and nothing else:
            // there is no seat to reserve.
            return;
        }

        $enrollment = Id::fromString($enrollmentId);

        if ($this->enrollments->get($enrollment) !== null) {
            return;
        }

        $this->commands->dispatch(new EnrollLearner(
            $enrollment,
            Id::fromString(self::text($payload, 'trainee_id') ?? ''),
            LearnerName::fromString(self::text($payload, 'name') ?? ''),
            Id::fromString($courseId),
            $event->occurredAt(),
        ));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function text(array $payload, string $key): ?string
    {
        $value = $payload[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}

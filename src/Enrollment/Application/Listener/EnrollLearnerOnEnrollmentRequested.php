<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Listener;

use Vakproef\Enrollment\Application\Command\EnrollLearner;
use Vakproef\Enrollment\Domain\Event\EnrollmentRequested;
use Vakproef\Enrollment\Domain\LearnerName;
use Vakproef\Shared\Application\CommandBus;

/**
 * The translation layer: an intent in, one command out. Idempotent by construction,
 * because a re-delivered intent event carries the same enrollment id.
 */
final readonly class EnrollLearnerOnEnrollmentRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(EnrollmentRequested $event): void
    {
        $this->commands->dispatch(new EnrollLearner(
            $event->enrollmentId(),
            $event->learnerId(),
            LearnerName::fromString($event->learnerName()),
            $event->courseId(),
            $event->occurredAt(),
        ));
    }
}

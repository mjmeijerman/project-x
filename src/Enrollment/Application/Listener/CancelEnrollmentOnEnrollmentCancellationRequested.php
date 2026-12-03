<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Listener;

use Vakproef\Enrollment\Application\Command\CancelEnrollment;
use Vakproef\Enrollment\Domain\Event\EnrollmentCancellationRequested;
use Vakproef\Shared\Application\CommandBus;

final readonly class CancelEnrollmentOnEnrollmentCancellationRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(EnrollmentCancellationRequested $event): void
    {
        $this->commands->dispatch(new CancelEnrollment($event->enrollmentId()));
    }
}

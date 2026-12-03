<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Listener;

use Vakproef\Enrollment\Application\Command\WithdrawEnrollment;
use Vakproef\Enrollment\Domain\Event\EnrollmentWithdrawalRequested;
use Vakproef\Shared\Application\CommandBus;

final readonly class WithdrawEnrollmentOnEnrollmentWithdrawalRequested
{
    public function __construct(private CommandBus $commands) {}

    public function handle(EnrollmentWithdrawalRequested $event): void
    {
        $this->commands->dispatch(new WithdrawEnrollment($event->enrollmentId()));
    }
}

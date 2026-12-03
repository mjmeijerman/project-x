<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Command;

use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Id;

/**
 * Dispatched by the listener on EnrollmentWithdrawalRequested, and by nothing else.
 */
final readonly class WithdrawEnrollment implements Command
{
    public function __construct(public Id $enrollmentId) {}

    public function commandName(): string
    {
        return 'enrollment.withdraw_enrollment';
    }
}

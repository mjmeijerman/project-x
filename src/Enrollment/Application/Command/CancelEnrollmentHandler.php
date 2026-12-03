<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Command;

use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Enrollment\Domain\Exception\EnrollmentNotFound;
use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Command\Command;

/**
 * All-or-nothing, like every command: the cancelled status is the only change.
 *
 * Nothing is deleted. A cancelled enrollment still says who followed which course, and
 * the certificate that may already have been issued for it keeps its own snapshot.
 */
final readonly class CancelEnrollmentHandler implements CommandHandler
{
    public function __construct(
        private EnrollmentRepository $enrollments,
        private TransactionManager $transactions,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof CancelEnrollment) {
            throw UnexpectedCommand::for(CancelEnrollment::class, $command::class);
        }

        $this->transactions->transactional(function () use ($command): void {
            $enrollment = $this->enrollments->get($command->enrollmentId);

            if ($enrollment === null) {
                throw EnrollmentNotFound::withId($command->enrollmentId);
            }

            $enrollment->cancel();

            $this->enrollments->save($enrollment);
        });
    }
}

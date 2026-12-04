<?php

declare(strict_types=1);

namespace App\Support;

use Vakproef\Certification\Infrastructure\Persistence\OutboxRelay as CertificationOutboxRelay;
use Vakproef\Enrollment\Infrastructure\Persistence\OutboxRelay as EnrollmentOutboxRelay;
use Vakproef\Shared\Application\Outbox\RelayReport;
use Vakproef\Trainee\Infrastructure\Persistence\OutboxRelay as TraineeOutboxRelay;

/**
 * The last hop of a chain, published before the response goes out.
 *
 * AGENTS.md says the response shows the end of the chain, and until now two user-visible
 * chains ended in an outbox row nobody published: the panel said "Uitnodiging verstuurd"
 * while no enrollment existed, and a trainee who passed the exam saw no certificate until
 * a relay happened to run. Neither was a queueing decision - both were a missing step.
 *
 * This is not permission to make steps synchronous. Only the hop the person on the other
 * side of the screen is looking at is relayed here, and only for the context that owns
 * it: the depth guard, the correlation id and the one-transaction-per-command rules are
 * untouched, because a relay is a separate command run with its own transaction.
 *
 * A relay no longer throws - one refusing row used to end the whole pass, so a row behind
 * it waited forever - which means this class has to ask. Every hop is relayed first, then
 * the first refusal is raised with the code it was recorded under: the panel shows one
 * sentence per refusal, whether the refusal came from a direct call or from a row.
 *
 * Everything else still leaves the context through the outbox and the scheduler.
 */
final readonly class OutboxNow
{
    public function __construct(
        private TraineeOutboxRelay $trainees,
        private EnrollmentOutboxRelay $enrollments,
        private CertificationOutboxRelay $certification,
    ) {}

    /**
     * An invitation's promise: the seat is an enrollment by the time the panel confirms.
     *
     * Enrollment listens for the relayed `trainee.trainee_invited` fact, so this one
     * relay is what turns "reserved" into a row - and it is idempotent, because the
     * listener finds the enrollment it already made and does nothing.
     */
    public function reservation(): void
    {
        $this->refuseIfFailed($this->trainees->relay());
    }

    /**
     * A passed exam: the enrollment's completion reaches Certification, the certificate
     * is issued, and its own fact is published in the same request.
     */
    public function certificate(): void
    {
        $enrollments = $this->enrollments->relay();
        $certification = $this->certification->relay();

        $this->refuseIfFailed($enrollments);
        $this->refuseIfFailed($certification);
    }

    private function refuseIfFailed(RelayReport $report): void
    {
        $refusal = RelayedRefusal::of($report);

        if ($refusal !== null) {
            throw $refusal;
        }
    }
}

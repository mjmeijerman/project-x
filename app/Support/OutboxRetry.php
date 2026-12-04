<?php

declare(strict_types=1);

namespace App\Support;

use Vakproef\Catalog\Infrastructure\Persistence\OutboxRelay as CatalogOutboxRelay;
use Vakproef\Certification\Infrastructure\Persistence\OutboxRelay as CertificationOutboxRelay;
use Vakproef\Enrollment\Infrastructure\Persistence\OutboxRelay as EnrollmentOutboxRelay;
use Vakproef\Shared\Domain\Id;
use Vakproef\Shared\Infrastructure\Appearance\SharedOutboxRelay;
use Vakproef\Trainee\Infrastructure\Persistence\OutboxRelay as TraineeOutboxRelay;

/**
 * The operator's "Opnieuw": one row, back in the queue, and nothing else.
 *
 * A relay marks a row it could not publish and moves on, so the panel needs a way to say
 * "this one, again" without pretending to publish it itself. Re-opening is a write to one
 * context's own table, which is why it happens in that context's relay and not here: this
 * class only knows which context a row came from, because the page that shows five tables
 * has to.
 *
 * A retry is a decision, not a schedule: the row goes back to `pending`, the scheduler
 * picks it up on its next pass, and a row that fails the same way lands on `failed` again.
 * Nothing is published inside the click, so a slow listener cannot hold up the panel and a
 * refusal cannot arrive as a stack trace.
 */
final readonly class OutboxRetry
{
    public function __construct(
        private CatalogOutboxRelay $catalog,
        private EnrollmentOutboxRelay $enrollment,
        private CertificationOutboxRelay $certification,
        private TraineeOutboxRelay $trainee,
        private SharedOutboxRelay $shared,
    ) {}

    public function reopen(string $context, Id $eventId): bool
    {
        return match ($context) {
            'catalog' => $this->catalog->reopen($eventId),
            'enrollment' => $this->enrollment->reopen($eventId),
            'certification' => $this->certification->reopen($eventId),
            'trainee' => $this->trainee->reopen($eventId),
            'shared' => $this->shared->reopen($eventId),
            default => false,
        };
    }
}

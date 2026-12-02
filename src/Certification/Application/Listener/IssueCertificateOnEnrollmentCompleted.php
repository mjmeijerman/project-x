<?php

declare(strict_types=1);

namespace Credentia\Certification\Application\Listener;

use Credentia\Certification\Application\Command\IssueCertificate;
use Credentia\Shared\Application\CommandBus;
use Credentia\Shared\Domain\Event\RehydratedEvent;
use Credentia\Shared\Domain\Id;

/**
 * The only way this context learns that an enrollment finished.
 *
 * It reads the event by name from the outbox payload - no class, no repository call
 * into Enrollment - so Certification keeps its promise never to import the context that
 * produced the fact.
 */
final readonly class IssueCertificateOnEnrollmentCompleted
{
    private const EVENT_NAME = 'enrollment.enrollment_completed';

    public function __construct(private CommandBus $commands) {}

    public function __invoke(RehydratedEvent $event): void
    {
        if ($event->eventName() !== self::EVENT_NAME) {
            return;
        }

        $payload = $event->payload();

        $this->commands->dispatch(new IssueCertificate(
            $event->eventId(),
            Id::fromString((string) $payload['learner_id']),
            (string) ($payload['learner_name'] ?? ''),
            Id::fromString((string) $payload['course_id']),
            new \DateTimeImmutable((string) $payload['occurred_at']),
        ));
    }
}

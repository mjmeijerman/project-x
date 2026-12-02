<?php

declare(strict_types=1);

use Credentia\Certification\Domain\Event\CertificateIssued;
use Credentia\Certification\Domain\Event\CertificateRevocationRequested;
use Credentia\Certification\Domain\Event\CertificateRevoked;

/*
 * These event names and payload keys are what the rest of the system sees; a rename
 * here is a breaking change for a consumer that is not in this repository yet.
 */

it('describes the issued fact', function (): void {
    $event = new CertificateIssued(uuid(90), at('2026-02-01 10:00:00'), uuid(500), 'CERT-2026-000123', uuid(2), uuid(3));

    expect($event->eventName())->toBe('certification.certificate_issued')
        ->and($event->eventId()->equals(uuid(90)))->toBeTrue()
        ->and($event->occurredAt())->toEqual(at('2026-02-01 10:00:00'))
        ->and($event->certificateId()->equals(uuid(500)))->toBeTrue()
        ->and($event->number())->toBe('CERT-2026-000123')
        ->and($event->payload())->toBe([
            'certificate_id' => uuid(500)->toString(),
            'number' => 'CERT-2026-000123',
            'learner_id' => uuid(2)->toString(),
            'course_id' => uuid(3)->toString(),
            'occurred_at' => '2026-02-01T10:00:00+00:00',
        ]);
});

it('describes the revoked fact', function (): void {
    $event = new CertificateRevoked(uuid(91), at('2026-03-01 12:00:00'), uuid(500), 'CERT-2026-000123', 'Verkeerde deelnemer');

    expect($event->eventName())->toBe('certification.certificate_revoked')
        ->and($event->eventId()->equals(uuid(91)))->toBeTrue()
        ->and($event->occurredAt())->toEqual(at('2026-03-01 12:00:00'))
        ->and($event->certificateId()->equals(uuid(500)))->toBeTrue()
        ->and($event->number())->toBe('CERT-2026-000123')
        ->and($event->reason())->toBe('Verkeerde deelnemer')
        ->and($event->payload())->toBe([
            'certificate_id' => uuid(500)->toString(),
            'number' => 'CERT-2026-000123',
            'reason' => 'Verkeerde deelnemer',
            'occurred_at' => '2026-03-01T12:00:00+00:00',
        ]);
});

it('describes a revocation request as an intent event', function (): void {
    $event = new CertificateRevocationRequested(uuid(92), at('2026-03-01 12:00:00'), uuid(500), 'Verkeerde deelnemer');

    expect($event->eventName())->toBe('certification.certificate_revocation_requested')
        ->and($event->eventId()->equals(uuid(92)))->toBeTrue()
        ->and($event->occurredAt())->toEqual(at('2026-03-01 12:00:00'))
        ->and($event->certificateId()->equals(uuid(500)))->toBeTrue()
        ->and($event->reason())->toBe('Verkeerde deelnemer')
        ->and($event->payload())->toBe([
            'certificate_id' => uuid(500)->toString(),
            'reason' => 'Verkeerde deelnemer',
            'occurred_at' => '2026-03-01T12:00:00+00:00',
        ]);
});

<?php

declare(strict_types=1);

namespace Vakproef\Certification\Infrastructure\Persistence;

use Vakproef\Certification\Domain\Certificate;
use Vakproef\Certification\Domain\CertificateReference;
use Vakproef\Shared\Domain\Id;

/**
 * The only place that knows the column shape of a certificate.
 */
final readonly class CertificateMapper
{
    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Certificate $certificate): array
    {
        return [
            'id' => $certificate->id()->toString(),
            'number' => $certificate->reference()->toString(),
            'learner_id' => $certificate->learnerId()->toString(),
            'learner_name' => $certificate->learnerName(),
            'course_id' => $certificate->courseId()->toString(),
            'course_title' => $certificate->courseTitle(),
            'issued_at' => $certificate->issuedAt()->format('Y-m-d H:i:s'),
            'revoked_at' => $certificate->revokedAt()?->format('Y-m-d H:i:s'),
            'revoke_reason' => $certificate->revokeReason(),
        ];
    }

    public function toDomain(CertificateRecord $record): Certificate
    {
        return Certificate::reconstitute(
            Id::fromString($record->id),
            CertificateReference::fromString($record->number),
            Id::fromString($record->learner_id),
            $record->learner_name,
            Id::fromString($record->course_id),
            $record->course_title,
            new \DateTimeImmutable($record->issued_at),
            $record->revoked_at === null ? null : new \DateTimeImmutable($record->revoked_at),
            $record->revoke_reason,
        );
    }
}

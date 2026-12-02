<?php

declare(strict_types=1);

namespace Credentia\Certification\Application\Query;

/**
 * What a page prints about a certificate: the snapshot as it was issued.
 */
final readonly class CertificateView
{
    public function __construct(
        public string $id,
        public string $number,
        public string $learnerId,
        public string $learnerName,
        public string $courseId,
        public ?string $courseTitle,
        public string $issuedAt,
        public ?string $revokedAt,
        public ?string $revokeReason,
    ) {}

    public function isRevoked(): bool
    {
        return $this->revokedAt !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'learner_id' => $this->learnerId,
            'learner_name' => $this->learnerName,
            'course_id' => $this->courseId,
            'course_title' => $this->courseTitle,
            'issued_at' => $this->issuedAt,
            'revoked_at' => $this->revokedAt,
            'revoke_reason' => $this->revokeReason,
        ];
    }
}

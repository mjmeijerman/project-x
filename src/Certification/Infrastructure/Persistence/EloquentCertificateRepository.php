<?php

declare(strict_types=1);

namespace Vakproef\Certification\Infrastructure\Persistence;

use Vakproef\Certification\Domain\Certificate;
use Vakproef\Certification\Domain\CertificateReference;
use Vakproef\Certification\Domain\CertificateRepository;
use Vakproef\Shared\Domain\Id;

final readonly class EloquentCertificateRepository implements CertificateRepository
{
    public function __construct(private CertificateMapper $mapper) {}

    public function get(Id $certificateId): ?Certificate
    {
        return $this->domain(CertificateRecord::query()->find($certificateId->toString()));
    }

    public function byReference(CertificateReference $reference): ?Certificate
    {
        return $this->domain(CertificateRecord::query()->where('number', $reference->toString())->first());
    }

    public function issuedTo(Id $learnerId, Id $courseId): ?Certificate
    {
        return $this->domain(CertificateRecord::query()
            ->where('learner_id', $learnerId->toString())
            ->where('course_id', $courseId->toString())
            ->first());
    }

    public function save(Certificate $certificate): void
    {
        CertificateRecord::query()->updateOrCreate(
            ['id' => $certificate->id()->toString()],
            $this->mapper->toAttributes($certificate),
        );
    }

    private function domain(?CertificateRecord $record): ?Certificate
    {
        return $record instanceof CertificateRecord ? $this->mapper->toDomain($record) : null;
    }
}

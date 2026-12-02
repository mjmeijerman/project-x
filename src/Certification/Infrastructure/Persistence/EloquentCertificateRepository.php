<?php

declare(strict_types=1);

namespace Credentia\Certification\Infrastructure\Persistence;

use Credentia\Certification\Domain\Certificate;
use Credentia\Certification\Domain\CertificateNumber;
use Credentia\Certification\Domain\CertificateRepository;
use Credentia\Shared\Domain\Id;

final readonly class EloquentCertificateRepository implements CertificateRepository
{
    public function __construct(private CertificateMapper $mapper) {}

    public function get(Id $certificateId): ?Certificate
    {
        return $this->domain(CertificateRecord::query()->find($certificateId->toString()));
    }

    public function byNumber(CertificateNumber $number): ?Certificate
    {
        return $this->domain(CertificateRecord::query()->where('number', $number->toString())->first());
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

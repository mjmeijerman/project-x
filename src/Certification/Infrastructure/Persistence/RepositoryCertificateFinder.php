<?php

declare(strict_types=1);

namespace Credentia\Certification\Infrastructure\Persistence;

use Credentia\Certification\Application\Query\CertificateView;
use Credentia\Certification\Application\Query\FindCertificate;
use Credentia\Certification\Domain\CertificateNumber;
use Credentia\Shared\Domain\Id;

final readonly class RepositoryCertificateFinder implements FindCertificate
{
    public function byId(Id $certificateId): ?CertificateView
    {
        return $this->view(CertificateRecord::query()->find($certificateId->toString()));
    }

    public function byNumber(CertificateNumber $number): ?CertificateView
    {
        return $this->view(CertificateRecord::query()->where('number', $number->toString())->first());
    }

    private function view(?CertificateRecord $record): ?CertificateView
    {
        if (! $record instanceof CertificateRecord) {
            return null;
        }

        return new CertificateView(
            $record->id,
            $record->number,
            $record->learner_id,
            $record->learner_name,
            $record->course_id,
            $record->course_title,
            (new \DateTimeImmutable($record->issued_at))->format(\DATE_ATOM),
            $record->revoked_at === null ? null : (new \DateTimeImmutable($record->revoked_at))->format(\DATE_ATOM),
            $record->revoke_reason,
        );
    }
}

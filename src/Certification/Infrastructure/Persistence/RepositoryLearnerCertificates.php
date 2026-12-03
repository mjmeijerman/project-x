<?php

declare(strict_types=1);

namespace Vakproef\Certification\Infrastructure\Persistence;

use Vakproef\Certification\Application\Query\FindLearnerCertificates;
use Vakproef\Certification\Application\Query\LearnerCertificate;
use Vakproef\Shared\Domain\Id;

final readonly class RepositoryLearnerCertificates implements FindLearnerCertificates
{
    public function forLearner(Id $learnerId): array
    {
        $certificates = [];

        foreach (CertificateRecord::query()->where('learner_id', $learnerId->toString())->orderByDesc('issued_at')->get() as $record) {
            $certificates[] = new LearnerCertificate(
                $record->number,
                $record->course_title,
                (new \DateTimeImmutable($record->issued_at))->format(\DATE_ATOM),
                $record->revoked_at === null ? null : (new \DateTimeImmutable($record->revoked_at))->format(\DATE_ATOM),
            );
        }

        return $certificates;
    }
}

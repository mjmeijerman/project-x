<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Infrastructure\Persistence;

use Credentia\Enrollment\Application\Query\EnrollmentView;
use Credentia\Enrollment\Application\Query\FindEnrollment;
use Credentia\Enrollment\Domain\EnrollmentRepository;
use Credentia\Shared\Domain\Id;

final readonly class RepositoryEnrollmentFinder implements FindEnrollment
{
    public function __construct(private EnrollmentRepository $enrollments) {}

    public function find(Id $enrollmentId): ?EnrollmentView
    {
        $enrollment = $this->enrollments->get($enrollmentId);

        if ($enrollment === null) {
            return null;
        }

        $completed = [];

        foreach ($enrollment->completedLessonIds() as $lessonId) {
            $completed[] = $lessonId->toString();
        }

        return new EnrollmentView(
            $enrollment->id()->toString(),
            $enrollment->learnerId()->toString(),
            $enrollment->courseId()->toString(),
            $enrollment->status()->value,
            $completed,
            $enrollment->completion()?->completedAt()->format(\DATE_ATOM),
        );
    }
}

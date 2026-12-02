<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Infrastructure\Persistence;

use Vakproef\Enrollment\Application\Query\EnrollmentView;
use Vakproef\Enrollment\Application\Query\FindEnrollment;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Shared\Domain\Id;

final readonly class RepositoryEnrollmentFinder implements FindEnrollment
{
    public function __construct(private EnrollmentRepository $enrollments) {}

    public function find(Id $enrollmentId): ?EnrollmentView
    {
        $enrollment = $this->enrollments->get($enrollmentId);

        if ($enrollment === null) {
            return null;
        }

        $curriculum = [];

        foreach ($enrollment->curriculum() as $lessonId) {
            $curriculum[] = $lessonId->toString();
        }

        $completed = [];

        foreach ($enrollment->completedLessonIds() as $lessonId) {
            $completed[] = $lessonId->toString();
        }

        return new EnrollmentView(
            $enrollment->id()->toString(),
            $enrollment->learnerId()->toString(),
            $enrollment->learnerName()->toString(),
            $enrollment->courseId()->toString(),
            $enrollment->status()->value,
            $curriculum,
            $completed,
            $enrollment->completion()?->completedAt()->format(\DATE_ATOM),
        );
    }
}

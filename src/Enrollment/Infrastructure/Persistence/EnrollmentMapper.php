<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Infrastructure\Persistence;

use Vakproef\Enrollment\Domain\CompletionRecord;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentStatus;
use Vakproef\Enrollment\Domain\LearnerName;
use Vakproef\Enrollment\Domain\Prerequisite;
use Vakproef\Enrollment\Domain\Progress;
use Vakproef\Enrollment\Domain\Quiz\Attempt;
use Vakproef\Shared\Domain\Id;

/**
 * Enrollment <-> row. The only place that knows what the columns look like.
 */
final readonly class EnrollmentMapper
{
    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Enrollment $enrollment): array
    {
        $curriculum = [];

        foreach ($enrollment->curriculum() as $lessonId) {
            $curriculum[] = $lessonId->toString();
        }

        $prerequisites = [];

        foreach ($enrollment->prerequisites() as $prerequisite) {
            $required = [];

            foreach ($prerequisite->requiredLessons() as $requiredLesson) {
                $required[] = $requiredLesson->toString();
            }

            $prerequisites[] = [
                'lesson_id' => $prerequisite->lessonId()->toString(),
                'required_lesson_ids' => $required,
            ];
        }

        return [
            'id' => $enrollment->id()->toString(),
            'learner_id' => $enrollment->learnerId()->toString(),
            'learner_name' => $enrollment->learnerName()->toString(),
            'course_id' => $enrollment->courseId()->toString(),
            'status' => $enrollment->status()->value,
            'curriculum' => $curriculum,
            'prerequisites' => $prerequisites,
            'enrolled_at' => $enrollment->enrolledAt()->format('Y-m-d H:i:s'),
            'completed_at' => $enrollment->completion()?->completedAt()->format('Y-m-d H:i:s'),
            'completed_lesson_count' => $enrollment->completion()?->lessonCount(),
        ];
    }

    /**
     * @param  list<Progress>  $progress
     * @param  list<Attempt>  $attempts
     * @param  array<string, string>  $lessonTitles  lesson id => title, from the curriculum this context projected
     */
    public function toDomain(EnrollmentRecord $record, array $progress, array $attempts = [], array $lessonTitles = []): Enrollment
    {
        $curriculum = [];

        foreach ($record->curriculum as $lessonId) {
            $curriculum[] = Id::fromString($lessonId);
        }

        $prerequisites = [];

        foreach ($record->prerequisites as $prerequisite) {
            $required = [];

            foreach ($prerequisite['required_lesson_ids'] as $requiredLesson) {
                $required[] = Id::fromString($requiredLesson);
            }

            $prerequisites[] = new Prerequisite(Id::fromString($prerequisite['lesson_id']), $required);
        }

        return Enrollment::reconstitute(
            Id::fromString($record->id),
            Id::fromString($record->learner_id),
            LearnerName::fromString($record->learner_name),
            Id::fromString($record->course_id),
            $curriculum,
            $prerequisites,
            new \DateTimeImmutable($record->enrolled_at),
            EnrollmentStatus::from($record->status),
            $progress,
            $record->completed_at === null
                ? null
                : new CompletionRecord(
                    Id::fromString($record->id),
                    new \DateTimeImmutable($record->completed_at),
                    (int) $record->completed_lesson_count,
                ),
            $attempts,
            $lessonTitles,
        );
    }
}

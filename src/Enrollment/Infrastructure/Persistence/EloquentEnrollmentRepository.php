<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Infrastructure\Persistence;

use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Enrollment\Domain\Progress;
use Vakproef\Enrollment\Domain\Quiz\Attempt;
use Vakproef\Enrollment\Infrastructure\Projection\CourseCurriculumRecord;
use Vakproef\Shared\Domain\Id;
use Vakproef\Shared\Domain\Quiz\Score;

final readonly class EloquentEnrollmentRepository implements EnrollmentRepository
{
    public function __construct(private EnrollmentMapper $mapper) {}

    public function get(Id $enrollmentId): ?Enrollment
    {
        $record = EnrollmentRecord::query()->find($enrollmentId->toString());

        if (! $record instanceof EnrollmentRecord) {
            return null;
        }

        // The lesson titles travel with the enrollment, from the curriculum this context
        // projected: a refusal that says "Rond eerst les Routing af" needs the name, and
        // the row that has it is the same row the enrollment was built from.
        return $this->mapper->toDomain(
            $record,
            $this->progressFor($enrollmentId),
            $this->attemptsFor($enrollmentId),
            CourseCurriculumRecord::query()->find($record->course_id)?->lessonTitles() ?? [],
        );
    }

    public function save(Enrollment $enrollment): void
    {
        EnrollmentRecord::query()->updateOrCreate(
            ['id' => $enrollment->id()->toString()],
            $this->mapper->toAttributes($enrollment),
        );

        LessonProgressRecord::query()->where('enrollment_id', $enrollment->id()->toString())->delete();

        foreach ($enrollment->progress() as $progress) {
            LessonProgressRecord::query()->create([
                'enrollment_id' => $progress->enrollmentId()->toString(),
                'lesson_id' => $progress->lessonId()->toString(),
                'completed_at' => $progress->completedAt()->format('Y-m-d H:i:s'),
            ]);
        }

        // Attempts are append-only, so an existing row is left exactly as it was: a
        // re-saved enrollment cannot rewrite what a trainee answered.
        foreach ($enrollment->attempts() as $attempt) {
            AttemptRecord::query()->insertOrIgnore([
                'id' => $attempt->id()->toString(),
                'enrollment_id' => $enrollment->id()->toString(),
                'owner_type' => $attempt->ownerType(),
                'owner_id' => $attempt->ownerId()->toString(),
                'answers' => json_encode($attempt->answers(), JSON_THROW_ON_ERROR),
                'score_basis_points' => $attempt->score()->basisPoints(),
                'passed' => $attempt->passed(),
                'recorded_at' => $attempt->recordedAt()->format('Y-m-d H:i:s'),
            ]);
        }
    }

    /**
     * @return list<Attempt>
     */
    private function attemptsFor(Id $enrollmentId): array
    {
        $attempts = [];

        /** @var AttemptRecord $row */
        foreach (AttemptRecord::query()->where('enrollment_id', $enrollmentId->toString())->orderBy('recorded_at')->orderBy('id')->get() as $row) {
            $attempts[] = new Attempt(
                Id::fromString($row->id),
                $row->owner_type,
                Id::fromString($row->owner_id),
                $row->answers,
                Score::fromBasisPoints((int) $row->score_basis_points),
                (bool) $row->passed,
                new \DateTimeImmutable($row->recorded_at),
            );
        }

        return $attempts;
    }

    /**
     * @return list<Progress>
     */
    private function progressFor(Id $enrollmentId): array
    {
        $progress = [];

        /** @var LessonProgressRecord $row */
        foreach (LessonProgressRecord::query()->where('enrollment_id', $enrollmentId->toString())->orderBy('id')->get() as $row) {
            $progress[] = new Progress(
                Id::fromString($row->enrollment_id),
                Id::fromString($row->lesson_id),
                new \DateTimeImmutable($row->completed_at),
            );
        }

        return $progress;
    }
}

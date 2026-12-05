<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Infrastructure\Persistence;

use Illuminate\Database\QueryException;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Enrollment\Domain\Exception\AlreadyEnrolled;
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

    public function hasActive(Id $learnerId, Id $courseId): bool
    {
        return EnrollmentRecord::query()
            ->where('learner_id', $learnerId->toString())
            ->where('course_id', $courseId->toString())
            ->where('status', 'active')
            ->exists();
    }

    public function save(Enrollment $enrollment): void
    {
        try {
            EnrollmentRecord::query()->updateOrCreate(
                ['id' => $enrollment->id()->toString()],
                $this->mapper->toAttributes($enrollment),
            );
        } catch (QueryException $refused) {
            // The second row for one learner in one course is refused by the index, not by
            // a check: two requests in flight both pass the command's question, and the
            // loser has to hear which rule it broke instead of a 500 (PW-01).
            if (! self::isDuplicateKey($refused)) {
                throw $refused;
            }

            throw AlreadyEnrolled::for($enrollment->learnerId(), $enrollment->courseId());
        }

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
     * MariaDB's "Duplicate entry" for a unique key, and nothing else: a refused write for
     * any other reason keeps its own exception and its own 500.
     */
    private static function isDuplicateKey(QueryException $refused): bool
    {
        return (string) $refused->getCode() === '23000'
            && (int) ($refused->errorInfo[1] ?? 0) === 1062;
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

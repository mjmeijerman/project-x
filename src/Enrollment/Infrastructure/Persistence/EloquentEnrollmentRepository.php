<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Infrastructure\Persistence;

use Credentia\Enrollment\Domain\Enrollment;
use Credentia\Enrollment\Domain\EnrollmentRepository;
use Credentia\Enrollment\Domain\Progress;
use Credentia\Shared\Domain\Id;

final readonly class EloquentEnrollmentRepository implements EnrollmentRepository
{
    public function __construct(private EnrollmentMapper $mapper) {}

    public function get(Id $enrollmentId): ?Enrollment
    {
        $record = EnrollmentRecord::query()->find($enrollmentId->toString());

        if (! $record instanceof EnrollmentRecord) {
            return null;
        }

        return $this->mapper->toDomain($record, $this->progressFor($enrollmentId));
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

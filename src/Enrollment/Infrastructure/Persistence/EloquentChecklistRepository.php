<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Builder;
use Vakproef\Enrollment\Domain\Checklist\LessonChecklist;
use Vakproef\Enrollment\Domain\ChecklistRepository;
use Vakproef\Shared\Domain\Id;

/**
 * Ticks <-> rows. One row per item this learner actually answered; the author's default
 * is content and never gets a row, which is why a fresh learner has none.
 *
 * Saving writes the states the aggregate has, and only those: the aggregate starts from
 * what was stored, so a replayed or unchanged request writes the same value it read.
 */
final readonly class EloquentChecklistRepository implements ChecklistRepository
{
    public function get(Id $enrollmentId, Id $lessonId): LessonChecklist
    {
        $states = [];

        /** @var LessonChecklistItemRecord $row */
        foreach ($this->query($enrollmentId, $lessonId)->get() as $row) {
            $states[$row->item_key] = (bool) $row->checked;
        }

        return LessonChecklist::reconstitute($enrollmentId, $lessonId, $states);
    }

    public function save(LessonChecklist $checklist): void
    {
        foreach ($checklist->states() as $key => $checked) {
            LessonChecklistItemRecord::query()->updateOrCreate(
                [
                    'enrollment_id' => $checklist->enrollmentId()->toString(),
                    'lesson_id' => $checklist->lessonId()->toString(),
                    'item_key' => $key,
                ],
                [
                    'checked' => $checked,
                    'recorded_at' => (new \DateTimeImmutable('now'))->format('Y-m-d H:i:s'),
                ],
            );
        }
    }

    /**
     * @return Builder<LessonChecklistItemRecord>
     */
    private function query(Id $enrollmentId, Id $lessonId): Builder
    {
        return LessonChecklistItemRecord::query()
            ->where('enrollment_id', $enrollmentId->toString())
            ->where('lesson_id', $lessonId);
    }
}

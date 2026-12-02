<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Application\Query;

/**
 * The read model a controller answers with: no aggregate, no Eloquent model.
 */
final readonly class EnrollmentView
{
    /**
     * @param  list<string>  $completedLessons
     */
    public function __construct(
        public string $id,
        public string $learnerId,
        public string $courseId,
        public string $status,
        public array $completedLessons,
        public ?string $completedAt,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'learner_id' => $this->learnerId,
            'course_id' => $this->courseId,
            'status' => $this->status,
            'completed_lessons' => $this->completedLessons,
            'completed_at' => $this->completedAt,
        ];
    }
}

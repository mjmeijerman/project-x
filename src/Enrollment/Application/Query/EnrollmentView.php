<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Application\Query;

/**
 * The read model a controller answers with: no aggregate, no Eloquent model.
 *
 * The curriculum is in it on purpose: it is the part of the response a caller can
 * only get from the projection, so a functional test that publishes a course in
 * Catalog and enrols without sending one sees the answer right there.
 */
final readonly class EnrollmentView
{
    /**
     * @param  list<string>  $curriculum
     * @param  list<string>  $completedLessons
     */
    public function __construct(
        public string $id,
        public string $learnerId,
        public string $learnerName,
        public string $courseId,
        public string $status,
        public array $curriculum,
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
            'learner_name' => $this->learnerName,
            'course_id' => $this->courseId,
            'status' => $this->status,
            'curriculum' => $this->curriculum,
            'completed_lessons' => $this->completedLessons,
            'completed_at' => $this->completedAt,
        ];
    }
}

<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for the enrollment aggregate. It never leaves this namespace:
 * the domain sees Enrollment, the database sees this.
 *
 * @property string $id
 * @property string $learner_id
 * @property string $learner_name
 * @property string $course_id
 * @property string $status
 * @property list<string> $curriculum
 * @property list<array{lesson_id: string, required_lesson_ids: list<string>}> $prerequisites
 * @property string $enrolled_at
 * @property string|null $completed_at
 * @property int|null $completed_lesson_count
 */
final class EnrollmentRecord extends Model
{
    public $incrementing = false;

    protected $connection = 'enrollment';

    protected $table = 'enrollments';

    protected $keyType = 'string';

    /** @var list<string> */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'curriculum' => 'array',
            'prerequisites' => 'array',
        ];
    }
}

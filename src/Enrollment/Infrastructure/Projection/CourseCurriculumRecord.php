<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Infrastructure\Projection;

use Illuminate\Database\Eloquent\Model;

/**
 * Enrollment's view of a course, fed only by Catalog's fact events.
 *
 * This is the boundary the whole design rests on: Enrollment reads a row it owns,
 * never Catalog's tables and never Catalog's code. The row version is what makes an
 * out-of-order delivery harmless - an older event loses to the row already there.
 *
 * @property string $course_id
 * @property int $version
 * @property string $status
 * @property string|null $title
 * @property list<array{lesson_id: string, title: string, position: int}> $lessons
 * @property list<array{lesson_id: string, required_lesson_ids: list<string>}> $prerequisites
 * @property string $source_event_id
 * @property string $updated_at
 */
final class CourseCurriculumRecord extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $connection = 'enrollment';

    protected $table = 'course_curriculum';

    protected $primaryKey = 'course_id';

    protected $keyType = 'string';

    /** @var list<string> */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'lessons' => 'array',
            'prerequisites' => 'array',
        ];
    }
}

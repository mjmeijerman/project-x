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
     * Lesson id => title, in the order Catalog published them.
     *
     * Read by the repository so a refusal can name the lesson that is still open; the
     * curriculum's own titles are the only names a lesson has before its text arrives.
     *
     * @return array<string, string>
     */
    public function lessonTitles(): array
    {
        $titles = [];

        foreach ($this->lessons ?? [] as $lesson) {
            if (! is_array($lesson) || ! isset($lesson['lesson_id'])) {
                continue;
            }

            $titles[(string) $lesson['lesson_id']] = (string) ($lesson['title'] ?? '');
        }

        return $titles;
    }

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

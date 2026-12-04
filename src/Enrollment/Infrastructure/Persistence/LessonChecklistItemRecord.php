<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * One stored answer of one learner about one item of one lesson's checklist.
 *
 * @property int $id
 * @property string $enrollment_id
 * @property string $lesson_id
 * @property string $item_key
 * @property bool $checked
 * @property string $recorded_at
 */
final class LessonChecklistItemRecord extends Model
{
    public $timestamps = false;

    protected $connection = 'enrollment';

    protected $table = 'lesson_checklist_items';

    /** @var list<string> */
    protected $guarded = [];
}

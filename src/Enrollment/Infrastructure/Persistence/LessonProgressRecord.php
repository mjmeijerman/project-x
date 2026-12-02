<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $enrollment_id
 * @property string $lesson_id
 * @property string $completed_at
 */
final class LessonProgressRecord extends Model
{
    public $timestamps = false;

    protected $connection = 'enrollment';

    protected $table = 'enrollment_progress';

    /** @var list<string> */
    protected $guarded = [];
}

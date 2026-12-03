<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $course_id
 * @property string $lesson_id
 * @property int|null $minutes
 * @property array<string, string> $title
 * @property array<string, string> $body
 * @property array<string, string> $objectives
 * @property array<string, string> $done_when
 */
final class LessonContentRecord extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $connection = 'enrollment';

    protected $table = 'enrollment_lesson_content';

    /** @var list<string> */
    protected $guarded = [];

    /** @var array<string, string> */
    protected $casts = [
        'title' => 'array',
        'body' => 'array',
        'objectives' => 'array',
        'done_when' => 'array',
    ];
}

<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $course_id
 * @property array<string, string> $title
 * @property array<string, string> $summary
 * @property int $version
 */
final class CourseContentRecord extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $connection = 'enrollment';

    protected $table = 'enrollment_course_content';

    protected $primaryKey = 'course_id';

    protected $keyType = 'string';

    /** @var list<string> */
    protected $guarded = [];

    /** @var array<string, string> */
    protected $casts = [
        'title' => 'array',
        'summary' => 'array',
    ];
}

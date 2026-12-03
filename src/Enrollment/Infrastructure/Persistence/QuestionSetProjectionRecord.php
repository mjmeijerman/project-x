<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $course_id
 * @property string $owner_type
 * @property string $owner_id
 * @property int|null $pass_mark
 * @property list<array<string, mixed>> $questions
 * @property int $version
 */
final class QuestionSetProjectionRecord extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $connection = 'enrollment';

    protected $table = 'enrollment_question_sets';

    /** @var list<string> */
    protected $guarded = [];

    /** @var array<string, string> */
    protected $casts = [
        'questions' => 'array',
    ];
}

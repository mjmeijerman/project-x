<?php

declare(strict_types=1);

namespace Credentia\Catalog\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $course_id
 * @property string $title
 * @property int $position
 */
final class CourseLessonRecord extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $connection = 'catalog';

    protected $table = 'course_lessons';

    protected $keyType = 'string';

    /** @var list<string> */
    protected $guarded = [];
}

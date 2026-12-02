<?php

declare(strict_types=1);

namespace Credentia\Catalog\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * One edge of the curriculum: lesson_id may only start once required_lesson_id is
 * complete.
 *
 * @property int $id
 * @property string $course_id
 * @property string $lesson_id
 * @property string $required_lesson_id
 */
final class CoursePrerequisiteRecord extends Model
{
    public $timestamps = false;

    protected $connection = 'catalog';

    protected $table = 'course_prerequisites';

    /** @var list<string> */
    protected $guarded = [];
}

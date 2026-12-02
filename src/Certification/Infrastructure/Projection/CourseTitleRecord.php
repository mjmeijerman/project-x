<?php

declare(strict_types=1);

namespace Credentia\Certification\Infrastructure\Projection;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $course_id
 * @property string $title
 * @property string $source_event_id
 * @property string $updated_at
 */
final class CourseTitleRecord extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $connection = 'certification';

    protected $table = 'certification_course_titles';

    protected $primaryKey = 'course_id';

    protected $keyType = 'string';

    /** @var list<string> */
    protected $guarded = [];
}

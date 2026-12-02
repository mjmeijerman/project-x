<?php

declare(strict_types=1);

namespace Credentia\Catalog\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Eloquent model for the course aggregate. It never leaves this namespace: the
 * domain sees Course, the database sees this.
 *
 * @property string $id
 * @property string $code
 * @property string $title
 * @property string $status
 * @property int $version
 * @property string $created_at
 * @property string|null $published_at
 * @property string|null $archived_at
 */
final class CourseRecord extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $connection = 'catalog';

    protected $table = 'courses';

    protected $keyType = 'string';

    /** @var list<string> */
    protected $guarded = [];

    /**
     * The curriculum, in the order the aggregate keeps it. Read by the panel to show a
     * lesson and to count them; the connection is this model's own, so no context is
     * read through another one.
     *
     * @return HasMany<CourseLessonRecord, $this>
     */
    public function lessons(): HasMany
    {
        return $this->hasMany(CourseLessonRecord::class, 'course_id')->orderBy('position');
    }
}

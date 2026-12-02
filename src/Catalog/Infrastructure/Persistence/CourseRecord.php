<?php

declare(strict_types=1);

namespace Credentia\Catalog\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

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
}

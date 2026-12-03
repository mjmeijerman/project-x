<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $course_id
 * @property string $owner_type
 * @property string $owner_id
 * @property int|null $pass_mark
 * @property int $version
 */
final class QuestionSetRecord extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $connection = 'catalog';

    protected $table = 'catalog_question_sets';

    protected $keyType = 'string';

    /** @var list<string> */
    protected $guarded = [];
}

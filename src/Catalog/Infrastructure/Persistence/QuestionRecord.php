<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $set_id
 * @property int $position
 * @property string $correct_option_id
 */
final class QuestionRecord extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $connection = 'catalog';

    protected $table = 'catalog_questions';

    protected $keyType = 'string';

    /** @var list<string> */
    protected $guarded = [];
}

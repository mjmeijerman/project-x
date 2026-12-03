<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $question_id
 * @property int $position
 */
final class QuestionOptionRecord extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $connection = 'catalog';

    protected $table = 'catalog_question_options';

    protected $keyType = 'string';

    /** @var list<string> */
    protected $guarded = [];
}

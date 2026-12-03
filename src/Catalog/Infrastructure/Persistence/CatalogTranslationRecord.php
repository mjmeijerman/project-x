<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * One localised value. Never leaves this namespace.
 *
 * @property string $entity_type
 * @property string $entity_id
 * @property string $field
 * @property string $locale
 * @property string $value
 */
final class CatalogTranslationRecord extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $connection = 'catalog';

    protected $table = 'catalog_translations';

    /** @var list<string> */
    protected $guarded = [];
}

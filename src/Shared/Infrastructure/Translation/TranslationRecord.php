<?php

declare(strict_types=1);

namespace Credentia\Shared\Infrastructure\Translation;

use Illuminate\Database\Eloquent\Model;

/**
 * One row per shipped key per locale: the shipped value lives in the lang files,
 * this table carries the override (or null when there is none).
 *
 * Synced from the files by `credentia:translations:sync`, so the rows cannot drift
 * from the shipped set and the admin resource has a record to edit.
 *
 * @property int $id
 * @property string $locale
 * @property string $key
 * @property string|null $value
 */
final class TranslationRecord extends Model
{
    protected $connection = 'shared';

    protected $table = 'translations';

    /** @var list<string> */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['value' => 'string'];
    }
}

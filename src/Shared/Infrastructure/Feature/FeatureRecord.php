<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Feature;

use Illuminate\Database\Eloquent\Model;

/**
 * One row per feature that somebody has turned.
 *
 * On the shared connection: a feature switch belongs to the instance, like the
 * appearance and the admin account, and to no bounded context (ADR-0004).
 *
 * @property string $key
 * @property bool $enabled
 */
final class FeatureRecord extends Model
{
    public $incrementing = false;

    protected $connection = 'shared';

    protected $table = 'features';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $guarded = [];
}

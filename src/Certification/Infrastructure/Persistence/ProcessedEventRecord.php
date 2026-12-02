<?php

declare(strict_types=1);

namespace Credentia\Certification\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $event_id
 * @property string $processed_at
 */
final class ProcessedEventRecord extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $connection = 'certification';

    protected $table = 'certification_processed_events';

    protected $primaryKey = 'event_id';

    protected $keyType = 'string';

    /** @var list<string> */
    protected $guarded = [];
}

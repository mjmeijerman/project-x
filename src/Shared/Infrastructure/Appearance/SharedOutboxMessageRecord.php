<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Appearance;

use Illuminate\Database\Eloquent\Model;

/**
 * The shared layer's own outbox: the fact events that belong to no bounded context.
 *
 * Named shared_outbox_messages for the same reason the context tables are prefixed:
 * a local stack points every schema at one database, and a shared table would
 * otherwise look like a context's table.
 *
 * @property string $event_id
 * @property string $event_name
 * @property int $sequence
 * @property array<string,mixed> $payload
 * @property string $occurred_at
 * @property string|null $correlation_id
 * @property string $status
 * @property int $attempts
 * @property string|null $last_error
 * @property string|null $failed_at
 */
final class SharedOutboxMessageRecord extends Model
{
    public const PENDING = 'pending';

    public const DISPATCHED = 'dispatched';

    /**
     * Finished: the fact will not be published unless a person re-opens the row.
     */
    public const FAILED = 'failed';

    public $incrementing = false;

    public $timestamps = false;

    protected $connection = 'shared';

    protected $table = 'shared_outbox_messages';

    protected $primaryKey = 'event_id';

    protected $keyType = 'string';

    /** @var list<string> */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}

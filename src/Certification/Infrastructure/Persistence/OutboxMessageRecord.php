<?php

declare(strict_types=1);

namespace Vakproef\Certification\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * This context's own outbox table.
 *
 * Named certification_outbox_messages, not outbox_messages, because the local and test
 * stacks point every context at one database: same shape as the other contexts' outbox,
 * never the same table (ADR-0004 forbids sharing a model between contexts).
 *
 * @property string $event_id
 * @property string $event_name
 * @property int $sequence
 * @property array<string, mixed> $payload
 * @property string $occurred_at
 * @property string|null $correlation_id
 * @property string $status
 * @property int $attempts
 * @property string|null $last_error
 * @property string|null $failed_at
 */
final class OutboxMessageRecord extends Model
{
    public const PENDING = 'pending';

    public const DISPATCHED = 'dispatched';

    /**
     * Finished: the fact will not be published unless a person re-opens the row.
     */
    public const FAILED = 'failed';

    public $incrementing = false;

    public $timestamps = true;

    protected $connection = 'certification';

    protected $table = 'certification_outbox_messages';

    protected $primaryKey = 'event_id';

    protected $keyType = 'string';

    /** @var list<string> */
    protected $guarded = [];

    /** @var array<string, string> */
    protected $casts = [
        'payload' => 'array',
    ];
}

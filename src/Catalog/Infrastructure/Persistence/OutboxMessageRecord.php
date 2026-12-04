<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * The catalog context's own outbox: one row per fact event that has to cross the
 * boundary. No shared model with Enrollment - that would be a join between two
 * schemas (ADR-0004).
 *
 * The table is named catalog_outbox_messages rather than outbox_messages because a
 * local stack and the test stack point every context at one database; in production
 * each context has its own schema and the prefix is simply harmless.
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
final class OutboxMessageRecord extends Model
{
    public const PENDING = 'pending';

    public const DISPATCHED = 'dispatched';

    /**
     * Finished: the fact will not be published unless a person re-opens the row.
     */
    public const FAILED = 'failed';

    public $incrementing = false;

    public $timestamps = false;

    protected $connection = 'catalog';

    protected $table = 'catalog_outbox_messages';

    protected $primaryKey = 'event_id';

    protected $keyType = 'string';

    /** @var list<string> */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
        ];
    }
}

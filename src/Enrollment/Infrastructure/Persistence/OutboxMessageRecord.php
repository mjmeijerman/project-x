<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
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

    protected $connection = 'enrollment';

    protected $table = 'outbox_messages';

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

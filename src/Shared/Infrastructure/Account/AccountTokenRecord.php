<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Account;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A single-use link, on the shared connection: an account link belongs to the instance,
 * not to a course and not to a context.
 *
 * @property string $id
 * @property string $audience
 * @property string $email
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 */
final class AccountTokenRecord extends Model
{
    public $incrementing = false;

    protected $connection = 'shared';

    protected $table = 'account_tokens';

    protected $primaryKey = 'id';

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
    ];
}

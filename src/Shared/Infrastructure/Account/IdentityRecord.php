<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Account;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for one identity: the address, the password hash and the second factor.
 *
 * It never leaves this namespace: the domain sees `Identity`, the database sees this. The
 * secret goes in through the model attribute and not through a query builder update,
 * because the encrypted cast lives here and an UPDATE that skipped it would write
 * plaintext into a column that claims to be encrypted.
 *
 * @property string $id
 * @property string $email
 * @property string|null $password
 * @property string|null $two_factor_method
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_confirmed_at
 * @property string|null $two_factor_recovery_codes
 */
final class IdentityRecord extends Model
{
    public $incrementing = false;

    protected $connection = 'shared';

    protected $table = 'identities';

    protected $keyType = 'string';

    /** @var list<string> */
    protected $hidden = ['password', 'two_factor_secret', 'two_factor_recovery_codes'];

    /** @var list<string> */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }
}

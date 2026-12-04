<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;
use Vakproef\Shared\Infrastructure\Account\IdentityRecord;

/**
 * One role of a person: the door that opens the learner shell.
 *
 * It reads the row the Trainee context writes, on its own connection and behind its own
 * guard (`trainee`): a trainee session is not a web session and not an admin session, so
 * the JSON API and the panel cannot be reached with one. Framework plumbing, so it lives
 * in App\: no domain rule is stored here, and nothing writes through this model.
 *
 * The password hash and the second factor are the person's, on the identity row this role
 * points at with `identity_id` - the same row the panel's role points at when one person
 * holds both. So a learner who is also an admin has one password, one second factor and one
 * sign-in. The address stays on this row because the learner's door is looked up by it; the
 * identity holds the unique claim on it. What else the row keeps is what the role is for:
 * the name, the status, the seat.
 *
 * Sanctum's trait gives the learner an API token and nothing else. The model is read-only
 * plumbing, so the token row is written by the tokens relation on the shared connection,
 * and the row it points at never changes here.
 *
 * @property string|null $identity_id
 */
final class TraineeUser extends Authenticatable
{
    use HasApiTokens;

    public $incrementing = false;

    /** @var list<string> */
    protected $hidden = ['password', 'remember_token'];

    protected $connection = 'trainee';

    protected $table = 'trainees';

    protected $keyType = 'string';

    private ?IdentityRecord $resolvedIdentity = null;

    public function identity(): ?IdentityRecord
    {
        if ($this->resolvedIdentity !== null) {
            return $this->resolvedIdentity;
        }

        $id = $this->getAttribute('identity_id');

        return $this->resolvedIdentity = is_string($id) && $id !== ''
            ? IdentityRecord::query()->whereKey($id)->first()
            : null;
    }

    public function getTwoFactorMethodAttribute(): ?string
    {
        $method = $this->identity()?->two_factor_method;

        return is_string($method) && $method !== '' ? $method : null;
    }

    /**
     * The column is on the identity; the domain calls it a hash. Eloquent's guard verifies
     * against whatever this returns, so the two can never disagree about the algorithm -
     * and a learner who is also an admin has exactly one answer to this question.
     */
    public function getAuthPassword(): string
    {
        return (string) $this->identity()?->password;
    }

    /**
     * The hash this account signs in with, read from the identity the role points at.
     *
     * Nothing of it is stored on the role row, and nothing may be written through it: a
     * write goes through the identity, so a person who holds both roles cannot end up with
     * two different passwords.
     */
    public function getPasswordAttribute(): ?string
    {
        $hash = $this->identity()?->password;

        return is_string($hash) && $hash !== '' ? $hash : null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'revoked_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }
}

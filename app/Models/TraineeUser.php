<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * The account a trainee signs in with.
 *
 * It reads the row the Trainee context writes, on its own connection and behind its own
 * guard (`trainee`): a trainee session is not a web session and not an admin session, so
 * the JSON API and the panel cannot be reached with one. Framework plumbing, so it lives
 * in App\: no domain rule is stored here, and nothing writes through this model.
 *
 * Sanctum's trait gives the learner an API token and nothing else. The model is read-only
 * plumbing, so the token row is written by the tokens relation on the shared connection,
 * and the row it points at never changes here.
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

    /**
     * The column is "password"; the domain calls it a hash. Eloquent's guard verifies
     * against whatever this returns, so the two can never disagree about the algorithm.
     */
    public function getAuthPassword(): string
    {
        return (string) $this->password;
    }

    /**
     * The second factor, on the row the learner's guard reads - the same three columns
     * and the same encrypted cast as the panel's account, so the two doors cannot
     * disagree about how a secret is kept.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'revoked_at' => 'datetime',
            'deleted_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }
}

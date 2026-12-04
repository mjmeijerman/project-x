<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;
use Vakproef\Shared\Infrastructure\Account\IdentityRecord;

/**
 * Eloquent model for the trainee aggregate. It never leaves this namespace: the domain
 * sees Trainee, the database sees this.
 *
 * The row is the *role*: a name, the address this door is looked up by, a status, the seat
 * an invitation reserved. Nothing here proves who the person is - the password hash and the
 * second factor are on the identity this row points at with `identity_id`, the same identity
 * the panel's row points at when one person holds both roles. The accessor below is how the
 * panel's learner list reads that identity without joining across connections.
 *
 * @property string $id
 * @property string|null $identity_id
 * @property string $name
 * @property string $email
 * @property string $status
 * @property string|null $invitation_token_hash
 * @property string|null $invitation_expires_at
 * @property string|null $invited_at
 * @property string|null $activated_at
 * @property string|null $course_id
 * @property string|null $enrollment_id
 * @property string|null $revoked_at
 * @property string|null $deleted_at
 */
final class TraineeRecord extends Model
{
    public $incrementing = false;

    protected $connection = 'trainee';

    protected $table = 'trainees';

    protected $keyType = 'string';

    /** @var list<string> */
    protected $guarded = [];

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
}

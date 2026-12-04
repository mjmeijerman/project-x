<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for the trainee aggregate. It never leaves this namespace: the domain
 * sees Trainee, the database sees this.
 *
 * @property string $id
 * @property string $name
 * @property string $email
 * @property string|null $password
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
}

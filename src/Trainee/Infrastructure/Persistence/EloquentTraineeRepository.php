<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Infrastructure\Persistence;

use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\Identities;
use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Domain\Email;
use Vakproef\Trainee\Domain\Trainee;
use Vakproef\Trainee\Domain\TraineeRepository;

/**
 * The learner's role rows, written next to the identity they point at.
 *
 * A save is two writes because a person is two rows: the identity gets the password hash
 * (only when this role is the last door on it - a learner who is also an admin must not
 * lose the password the panel's door already had), and the role keeps the name, the
 * address it is looked up by, the status, the seat and the invitation.
 *
 * `byEmail` asks the role's own table, not the identity's, because that is what the door
 * asks: a learner session is resolved from the learner's row. What the identity adds is the
 * password every door checks, so an address that already signs in as an admin is one person
 * with a seat rather than a second account - and the invitation command can see that.
 */
final readonly class EloquentTraineeRepository implements TraineeRepository
{
    public function __construct(
        private TraineeMapper $mapper,
        private Identities $identities,
    ) {}

    public function get(Id $traineeId): ?Trainee
    {
        return $this->one(TraineeRecord::query()->find($traineeId->toString()));
    }

    public function byEmail(Email $email): ?Trainee
    {
        return $this->one(TraineeRecord::query()->where('email', $email->toString())->first());
    }

    public function byToken(string $tokenHash): ?Trainee
    {
        return $this->one(TraineeRecord::query()->where('invitation_token_hash', $tokenHash)->first());
    }

    public function byTokenForUpdate(string $tokenHash): ?Trainee
    {
        // `FOR UPDATE`, not "read and hope": the second caller blocks here until the first
        // one's transaction ends, and then reads the row as it now is.
        return $this->one(
            TraineeRecord::query()->where('invitation_token_hash', $tokenHash)->lockForUpdate()->first(),
        );
    }

    public function save(Trainee $trainee): void
    {
        $id = $trainee->id()->toString();
        $email = $trainee->email()->toString();
        $hash = $trainee->passwordHash();

        $existing = TraineeRecord::query()->find($id);

        if ($existing === null) {
            // A new role row: the person may already have an identity from the panel's
            // door, in which case this binds to it instead of inventing a second one.
            $identity = $this->identities->claim($email, $hash);

            TraineeRecord::query()->create(
                $this->mapper->toAttributes($trainee) + ['identity_id' => $identity->id],
            );

            return;
        }

        $identityId = $existing->identity_id;

        TraineeRecord::query()->whereKey($id)->update($this->mapper->toAttributes($trainee));

        if (! is_string($identityId) || $identityId === '') {
            return;
        }

        if ($this->identities->heldByOthers($identityId, Audience::Trainee, $id)) {
            return;
        }

        $identity = $this->identities->byId($identityId);

        if ($identity !== null && $identity->email !== $email) {
            $this->identities->rename($identityId, $email);
        }

        // A null hash is "this role has none of its own" for the learner who signs in with
        // the password the panel's door already gave them - except for a deleted person,
        // whose hash is taken away on purpose.
        if ($hash !== null || $trainee->isDeleted()) {
            $this->identities->setPassword($identityId, $hash);
        }
    }

    public function delete(Id $traineeId): void
    {
        $record = TraineeRecord::query()->find($traineeId->toString());

        if ($record === null) {
            return;
        }

        $identityId = $record->identity_id;

        TraineeRecord::query()->whereKey($traineeId->toString())->delete();

        if (is_string($identityId) && $identityId !== '') {
            $this->identities->forgetIfUnclaimed($identityId);
        }
    }

    private function one(?TraineeRecord $record): ?Trainee
    {
        return $record instanceof TraineeRecord
            ? $this->mapper->toDomain($record, $record->identity())
            : null;
    }
}

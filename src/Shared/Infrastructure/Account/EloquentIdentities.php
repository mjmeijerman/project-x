<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Account;

use App\Models\AdminUser;
use App\Models\TraineeUser;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\Identities;
use Vakproef\Shared\Domain\Account\Identity;
use Vakproef\Shared\Domain\Id;

/**
 * The identities, on the shared connection.
 *
 * Thin on purpose: the unique index on the address is the invariant, and the decisions a
 * person would recognise - "this address already signs in, so it gets a seat and not a
 * second password" - live in the command that asks. What this class knows is where the
 * rows are, which doors a row is used on, and when a row has become a password nobody
 * can reach.
 */
final readonly class EloquentIdentities implements Identities
{
    public function byEmail(string $email): ?Identity
    {
        $row = IdentityRecord::query()->where('email', $email)->first();

        return $row === null ? null : self::view($row);
    }

    public function byId(string $id): ?Identity
    {
        $row = IdentityRecord::query()->whereKey($id)->first();

        return $row === null ? null : self::view($row);
    }

    public function claim(string $email, ?string $passwordHash): Identity
    {
        $row = IdentityRecord::query()->where('email', $email)->first();

        if ($row === null) {
            $row = IdentityRecord::query()->create([
                'id' => Id::generate()->toString(),
                'email' => $email,
                'password' => $passwordHash,
            ]);

            return self::view($row);
        }

        // A hash of null is "this role has none of its own", not "clear it": the learner
        // row of a person who is also an admin is written with null and must keep the
        // password the panel's door already had.
        if ($passwordHash !== null && $row->password !== $passwordHash) {
            $row->password = $passwordHash;
            $row->save();
        }

        return self::view($row);
    }

    public function setPassword(string $id, ?string $passwordHash): void
    {
        $row = IdentityRecord::query()->whereKey($id)->first();

        if ($row === null) {
            return;
        }

        $row->password = $passwordHash;
        $row->save();
    }

    public function rename(string $id, string $email): void
    {
        IdentityRecord::query()->whereKey($id)->update(['email' => $email]);
    }

    public function audiences(string $id): array
    {
        $audiences = [];

        if (self::adminRoleExists($id)) {
            $audiences[] = Audience::Admin;
        }

        if (self::traineeRoleExists($id)) {
            $audiences[] = Audience::Trainee;
        }

        return $audiences;
    }

    public function forgetIfUnclaimed(string $id): void
    {
        if (self::adminRoleExists($id) || self::traineeRoleExists($id)) {
            return;
        }

        IdentityRecord::query()->whereKey($id)->delete();
    }

    public function heldByOthers(string $id, Audience $audience, string $accountId): bool
    {
        $admin = AdminUser::query()
            ->where('identity_id', $id)
            ->when($audience->isAdmin(), fn ($query) => $query->whereKeyNot($accountId))
            ->exists();

        if ($admin) {
            return true;
        }

        return TraineeUser::query()
            ->where('identity_id', $id)
            ->when(! $audience->isAdmin(), fn ($query) => $query->whereKeyNot($accountId))
            ->exists();
    }

    private static function adminRoleExists(string $identityId): bool
    {
        return AdminUser::query()
            ->where('identity_id', $identityId)
            ->whereNull('revoked_at')
            ->whereNull('deleted_at')
            ->exists();
    }

    private static function traineeRoleExists(string $identityId): bool
    {
        return TraineeUser::query()
            ->where('identity_id', $identityId)
            ->whereNull('revoked_at')
            ->whereNull('deleted_at')
            ->exists();
    }

    private static function view(IdentityRecord $row): Identity
    {
        return new Identity(
            (string) $row->getKey(),
            (string) $row->email,
            $row->password === null ? null : (string) $row->password,
        );
    }
}

<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Account;

use App\Models\AdminUser;
use Illuminate\Database\QueryException;
use Vakproef\Shared\Domain\Account\Admin;
use Vakproef\Shared\Domain\Account\AdminAccount;
use Vakproef\Shared\Domain\Account\AdminAccounts;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\Identities;
use Vakproef\Shared\Domain\Exception\AdminEmailAlreadyInUse;

/**
 * The panel's role rows, read and written next to the identity they point at.
 *
 * Deliberately thin: the rules that need a decision (not yourself, not the last admin)
 * live in the aggregate and in the command that owns a transaction. This class is where SQL
 * meets those decisions, and it is the one place that knows a person is two rows now: the
 * identity gets the password hash and the second factor, the role keeps the name, the
 * address it is looked up by, and whether access was revoked.
 *
 * The identity is only touched when this is the last door pointing at it - deleting an
 * admin who is also a learner must not take that person's password with it.
 */
final readonly class EloquentAdminAccounts implements AdminAccounts
{
    /**
     * Facts an account's own lifecycle leaves behind. They name the admin because that is
     * what happened to them, not because somebody else's record depends on the row, so
     * they are not a reason to keep a tombstone.
     */
    private const OWN_LIFECYCLE = [
        'admin.admin_invited',
        'admin.admin_password_set',
        'admin.admin_removal_requested',
        'admin.admin_access_revoked',
        'admin.admin_deleted',
    ];

    public function __construct(private Identities $identities) {}

    public function byEmail(string $email): ?AdminAccount
    {
        $row = AdminUser::query()->where('email', $email)->first();

        return $row === null ? null : self::view($row);
    }

    public function byId(string $id): ?AdminAccount
    {
        $key = self::rowKey($id);
        $row = $key === null ? null : AdminUser::query()->whereKey($key)->first();

        return $row === null ? null : self::view($row);
    }

    public function create(string $name, string $email, string $passwordHash): string
    {
        try {
            $identity = $this->identities->claim($email, $passwordHash);

            $row = AdminUser::query()->create([
                'name' => $name,
                'email' => $identity->email,
                'identity_id' => $identity->id,
            ]);
        } catch (QueryException $refused) {
            // Two submits for one address both pass the command's question and the second
            // one is refused by the index, not by a check (PW-01, and the enrollment
            // repository's ``save``): a slow panel link is a double click, and the loser
            // has to hear which rule it broke instead of a 500 - and instead of a browser
            // journey that waits a minute for a mail the crashed request never sent.
            if (! self::isDuplicateKey($refused)) {
                throw $refused;
            }

            throw AdminEmailAlreadyInUse::for($email);
        }

        return (string) $row->getKey();
    }

    public function setPassword(string $id, string $passwordHash): void
    {
        $identityId = $this->identityId($id);

        if ($identityId !== null) {
            $this->identities->setPassword($identityId, $passwordHash);
        }
    }

    public function find(string $id): ?Admin
    {
        $key = self::rowKey($id);
        $row = $key === null ? null : AdminUser::query()->whereKey($key)->first();

        if ($row === null) {
            return null;
        }

        $identity = $row->identity();
        $hash = $identity === null || $identity->password === null || $identity->password === ''
            ? null
            : (string) $identity->password;

        return Admin::reconstitute(
            (string) $row->getKey(),
            (string) $row->name,
            (string) $row->email,
            $hash,
            $row->remember_token === null ? null : (string) $row->remember_token,
            self::moment($row->revoked_at),
            self::moment($row->deleted_at),
        );
    }

    public function save(Admin $admin): void
    {
        $key = self::rowKey($admin->id());

        // Nothing to write, and nowhere to write it: an id this table cannot have is not
        // this table's row, and updating the one whose key its leading digits spell would
        // be the worst possible answer.
        if ($key === null) {
            return;
        }

        AdminUser::query()->whereKey($key)->update([
            'name' => $admin->name(),
            'email' => $admin->email(),
            'remember_token' => $admin->rememberToken(),
            'revoked_at' => $admin->revokedAt()?->format('Y-m-d H:i:s'),
            'deleted_at' => $admin->deletedAt()?->format('Y-m-d H:i:s'),
        ]);

        $identityId = $this->identityId($admin->id());

        if ($identityId === null) {
            return;
        }

        // The tombstone's address and the thrown-away hash are the *person's*, so they are
        // only written while this person has no other door to sign in on.
        if ($this->identities->heldByOthers($identityId, Audience::Admin, $admin->id())) {
            return;
        }

        $identity = $this->identities->byId($identityId);

        if ($identity !== null && $identity->email !== $admin->email()) {
            $this->identities->rename($identityId, $admin->email());
        }

        $this->identities->setPassword($identityId, $admin->passwordHash());
    }

    public function forget(string $id): void
    {
        $key = self::rowKey($id);

        // Same rule as `save()`: a key this table cannot have names no row, and deleting
        // the row whose key its first digits spell would delete the wrong person.
        if ($key === null) {
            return;
        }

        $identityId = $this->identityId($id);

        AdminUser::query()->whereKey($key)->delete();

        if ($identityId !== null) {
            $this->identities->forgetIfUnclaimed($identityId);
        }
    }

    public function activeCountExcept(string $id): int
    {
        $key = self::rowKey($id);

        $query = AdminUser::query()
            ->whereNull('revoked_at')
            ->whereNull('deleted_at')
            ->lockForUpdate();

        // An id that is no key excludes nobody, which is the truth about it; handing it to
        // the query would exclude the row whose key its first digits spell.
        if ($key !== null) {
            $query->whereKeyNot($key);
        }

        return $query->count();
    }

    public function hasForeignHistory(string $id): bool
    {
        return AdminUser::query()
            ->getConnection()
            ->table('shared_outbox_messages')
            ->whereNotIn('event_name', self::OWN_LIFECYCLE)
            ->where('payload->admin_id', $id)
            ->exists();
    }

    /**
     * A key this table can have, or null.
     *
     * The key is an auto-increment integer and the strings that reach these methods are
     * not: the panel reserves a UUID v4 for an invitation before any row exists, and the
     * command that creates the account passes that reservation to `byId()` to ask "was
     * this intent already dispatched?". MariaDB compares an integer column with a string by
     * turning the string into a number, and '1a3f…' is 1 - so that question used to be
     * answered with the first admin, the command read it as "already dispatched", and the
     * invitation wrote no row, minted no link and sent no mail while the panel said it was
     * sent. A red browser journey then waited a minute for a mail that never existed.
     *
     * An id that is not a run of digits is no key at all, and no query is run for it.
     */
    private static function rowKey(string $id): ?string
    {
        return preg_match('/^[1-9][0-9]{0,17}$/', $id) === 1 ? $id : null;
    }

    private function identityId(string $id): ?string
    {
        $key = self::rowKey($id);

        $value = $key === null ? null : AdminUser::query()->whereKey($key)->value('identity_id');

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * A column that is either a string (a raw query) or a Carbon (the model's cast).
     */
    private static function moment(mixed $value): ?\DateTimeImmutable
    {
        if ($value instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($value);
        }

        if (! is_string($value) || $value === '') {
            return null;
        }

        return new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
    }

    /**
     * MariaDB's "Duplicate entry" for a unique key, and nothing else: a refused write for
     * any other reason keeps its own exception and its own 500.
     */
    private static function isDuplicateKey(QueryException $refused): bool
    {
        return (string) $refused->getCode() === '23000'
            && (int) ($refused->errorInfo[1] ?? 0) === 1062;
    }

    private static function view(AdminUser $row): AdminAccount
    {
        return new AdminAccount(
            (string) $row->getKey(),
            (string) $row->name,
            (string) $row->email,
            self::moment($row->revoked_at),
            self::moment($row->deleted_at),
        );
    }
}

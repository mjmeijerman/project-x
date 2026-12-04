<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Account;

use App\Models\AdminUser;
use Vakproef\Shared\Domain\Account\Admin;
use Vakproef\Shared\Domain\Account\AdminAccount;
use Vakproef\Shared\Domain\Account\AdminAccounts;

/**
 * The panel accounts, read and written through the model the panel authenticates with.
 *
 * Deliberately thin: the address index is the only invariant the row itself holds, and
 * the rules that do need a decision (not yourself, not the last admin) live in the
 * aggregate and in the command that owns a transaction. This class is where SQL meets
 * those decisions.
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

    public function byEmail(string $email): ?AdminAccount
    {
        $row = AdminUser::query()->where('email', $email)->first();

        return $row === null ? null : self::view($row);
    }

    public function byId(string $id): ?AdminAccount
    {
        $row = AdminUser::query()->whereKey($id)->first();

        return $row === null ? null : self::view($row);
    }

    public function create(string $name, string $email, string $passwordHash): string
    {
        $row = AdminUser::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => $passwordHash,
        ]);

        return (string) $row->getKey();
    }

    public function setPassword(string $id, string $passwordHash): void
    {
        AdminUser::query()->whereKey($id)->update(['password' => $passwordHash]);
    }

    public function find(string $id): ?Admin
    {
        $row = AdminUser::query()->whereKey($id)->first();

        if ($row === null) {
            return null;
        }

        return Admin::reconstitute(
            (string) $row->getKey(),
            (string) $row->name,
            (string) $row->email,
            $row->password === null ? null : (string) $row->password,
            $row->remember_token === null ? null : (string) $row->remember_token,
            self::moment($row->revoked_at),
            self::moment($row->deleted_at),
        );
    }

    public function save(Admin $admin): void
    {
        AdminUser::query()->whereKey($admin->id())->update([
            'name' => $admin->name(),
            'email' => $admin->email(),
            'password' => $admin->passwordHash(),
            'remember_token' => $admin->rememberToken(),
            'revoked_at' => $admin->revokedAt()?->format('Y-m-d H:i:s'),
            'deleted_at' => $admin->deletedAt()?->format('Y-m-d H:i:s'),
        ]);
    }

    public function forget(string $id): void
    {
        AdminUser::query()->whereKey($id)->delete();
    }

    public function activeCountExcept(string $id): int
    {
        return AdminUser::query()
            ->whereKeyNot($id)
            ->whereNull('revoked_at')
            ->whereNull('deleted_at')
            ->lockForUpdate()
            ->count();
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

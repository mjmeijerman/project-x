<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Account;

use App\Models\AdminUser;
use Vakproef\Shared\Domain\Account\AdminAccount;
use Vakproef\Shared\Domain\Account\AdminAccounts;

/**
 * The panel accounts, read and written through the model the panel authenticates with.
 *
 * Deliberately thin: an admin has no invariant of their own beyond "one row per
 * address", which the unique index already holds. What somebody knows is not a domain
 * rule here either - the panel's guard decides who gets in.
 */
final readonly class EloquentAdminAccounts implements AdminAccounts
{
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

    private static function view(AdminUser $row): AdminAccount
    {
        return new AdminAccount((string) $row->getKey(), (string) $row->name, (string) $row->email);
    }
}

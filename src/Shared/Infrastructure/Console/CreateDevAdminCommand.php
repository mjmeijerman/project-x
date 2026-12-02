<?php

declare(strict_types=1);

namespace Credentia\Shared\Infrastructure\Console;

use App\Models\AdminUser;
use Illuminate\Console\Command;

/**
 * The demo admin of a local stack, so a fresh clone can open /admin without a
 * command first.
 *
 * Its password is in the README, so it may not exist anywhere a real person signs
 * in: the command refuses outside local and testing, and the entrypoint calls it
 * only for those environments. An account that already exists is left alone, so a
 * password someone changed by hand survives every restart.
 */
final class CreateDevAdminCommand extends Command
{
    public const EMAIL = 'admin@markmeijerman.eu';

    public const PASSWORD = 'admin';

    protected $signature = 'credentia:dev-admin {--check : Report whether the demo admin exists, and fail when it does not}';

    protected $description = 'Create the demo admin of a local or testing stack, and refuse anywhere else';

    public function handle(): int
    {
        $environment = $this->getLaravel()->environment();

        if (! in_array($environment, ['local', 'testing'], true)) {
            $this->error(sprintf('Refusing: the demo password is public, so this account exists in local and testing only, never in %s.', $environment));

            return self::FAILURE;
        }

        if ((bool) $this->option('check')) {
            $exists = AdminUser::query()->where('email', self::EMAIL)->exists();

            $this->line(sprintf('Demo admin %s %s.', self::EMAIL, $exists ? 'exists' : 'is missing'));

            return $exists ? self::SUCCESS : self::FAILURE;
        }

        $admin = AdminUser::query()->firstOrCreate(
            ['email' => self::EMAIL],
            ['name' => 'Demo-beheerder', 'password' => self::PASSWORD],
        );

        $this->info($admin->wasRecentlyCreated
            ? sprintf('Demo admin %s created.', self::EMAIL)
            : sprintf('Demo admin %s already exists, left untouched.', self::EMAIL));

        return self::SUCCESS;
    }
}

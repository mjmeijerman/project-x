<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Console;

use App\Models\AdminUser;
use Illuminate\Console\Command;
use Vakproef\Shared\Application\Account\AccountPasswordHasher;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Account\AdminAccounts;
use Vakproef\Shared\Domain\Account\TwoFactorMethod;
use Vakproef\Shared\Domain\Event\AdminTwoFactorEnrolmentRequested;
use Vakproef\Shared\Domain\Id;
use Vakproef\Shared\Infrastructure\Account\DemoTwoFactor;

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

    protected $signature = 'vakproef:dev-admin {--check : Report whether the demo admin exists, and fail when it does not}';

    protected $description = 'Create the demo admin of a local or testing stack, and refuse anywhere else';

    public function handle(): int
    {
        $environment = $this->getLaravel()->environment();

        if (! in_array($environment, ['local', 'testing'], true)) {
            $this->error(sprintf('Refusing: the demo password is public, so this account exists in local and testing only, never in %s.', $environment));

            return self::FAILURE;
        }

        if ((bool) $this->option('check')) {
            $exists = app(AdminAccounts::class)->byEmail(self::EMAIL) !== null;

            $this->line(sprintf('Demo admin %s %s.', self::EMAIL, $exists ? 'exists' : 'is missing'));

            return $exists ? self::SUCCESS : self::FAILURE;
        }

        $admins = app(AdminAccounts::class);
        $known = $admins->byEmail(self::EMAIL);

        $id = $known === null
            ? $admins->create('Demo-beheerder', self::EMAIL, app(AccountPasswordHasher::class)->make(self::PASSWORD))
            : $known->id;

        $admin = AdminUser::query()->whereKey($id)->firstOrFail();

        $this->info($known === null
            ? sprintf('Demo admin %s created.', self::EMAIL)
            : sprintf('Demo admin %s already exists, left untouched.', self::EMAIL));

        // The demo account has to be able to sign in on a stack where the second factor
        // is mandatory, so it gets the fixed key - through the same intent event the
        // enrolment page dispatches, because a console command is not allowed to write
        // a factor by hand.
        if ($admin->two_factor_method === null) {
            app(EventDispatcher::class)->dispatch(new AdminTwoFactorEnrolmentRequested(
                Id::generate(),
                new \DateTimeImmutable('now'),
                (string) $admin->getKey(),
                TwoFactorMethod::App,
                DemoTwoFactor::keyFor(self::EMAIL),
                new \DateTimeImmutable('now'),
                DemoTwoFactor::recoveryCodeHashes(),
            ));
        }

        $this->line(sprintf('Second factor: app (TOTP), key %s', DemoTwoFactor::keyFor(self::EMAIL)));
        $this->line(sprintf('otpauth URI: %s', DemoTwoFactor::uri(self::EMAIL)));
        $this->line('Recovery codes: '.implode(' ', DemoTwoFactor::recoveryCodes()));

        return self::SUCCESS;
    }
}

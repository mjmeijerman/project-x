<?php

declare(strict_types=1);

namespace Credentia\Shared\Infrastructure\Console;

use App\Models\AdminUser;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Creates the one admin account an instance has. `make admin` wraps this.
 *
 * There is no public registration and no password-reset flow: an operator runs
 * this on the server, which is the same thing that keeps the admin out of reach
 * of the learner portal.
 */
final class CreateAdminCommand extends Command
{
    protected $signature = 'credentia:admin {email : The address the admin signs in with} {--name= : The display name} {--password= : Set a password instead of generating one}';

    protected $description = 'Create or update an admin user for the panel';

    public function handle(): int
    {
        $email = $this->argument('email');

        if (! is_string($email) || filter_var($email, \FILTER_VALIDATE_EMAIL) === false) {
            $this->error('A valid email address is required.');

            return self::INVALID;
        }

        $password = $this->option('password');
        $generated = ! is_string($password) || $password === '';

        if ($generated) {
            $password = Str::password(20);
        }

        $name = $this->option('name');

        $admin = AdminUser::query()->updateOrCreate(
            ['email' => $email],
            ['name' => is_string($name) && $name !== '' ? $name : Str::before($email, '@'), 'password' => $password],
        );

        $this->info(sprintf('Admin %s is ready (%s).', $admin->email, $generated ? 'generated password below' : 'password set'));

        if ($generated) {
            $this->line($password);
        }

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * The one account that may open the admin panel.
 *
 * It lives in the shared schema, on its own guard (`admin`) and its own table: a
 * learner session is not an admin session. Framework plumbing, so it lives in App\
 * and not in a bounded context: no domain rule is stored here.
 */
#[Fillable(['name', 'email', 'password', 'locale'])]
#[Hidden(['password', 'remember_token'])]
final class AdminUser extends Authenticatable implements FilamentUser
{
    protected $connection = 'shared';

    protected $table = 'admin_users';

    /**
     * The admin's chosen panel language, or null when they never chose one.
     */
    public function language(): ?string
    {
        return is_string($this->locale) && $this->locale !== '' ? $this->locale : null;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        // While a learner's session is borrowed the panel is closed: the admin guard is
        // still signed in, so without this the borrowed session could walk back into
        // /admin. Ending the impersonation is the only way in, and that is one click.
        if (session()->has('impersonator_id')) {
            return false;
        }

        // One instance, one admin account, created on the server by `make admin`:
        // there is nobody else the guard could let in.
        return true;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }
}

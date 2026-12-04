<?php

declare(strict_types=1);

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * The one account that may open the admin panel.
 *
 * It lives in the shared schema, on its own guard (`admin`) and its own table: a
 * learner session is not an admin session. Framework plumbing, so it lives in App\
 * and not in a bounded context: no domain rule is stored here.
 *
 * Sanctum's trait is here for the token, not for a session: the JSON API signs nobody in
 * with a cookie, and a token is issued to this account by an operator who already has the
 * shell, which is what keeps the second factor in front of it.
 */
#[Fillable(['name', 'email', 'password', 'locale', 'revoked_at', 'deleted_at'])]
#[Hidden(['password', 'remember_token'])]
final class AdminUser extends Authenticatable implements FilamentUser
{
    use HasApiTokens;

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
        // there is nobody else the guard could let in - unless access was taken away.
        // The account provider already refuses to resolve a revoked row, and this is the
        // second lock: a session that was signed in a moment ago is worthless now.
        if ($this->revoked_at !== null || $this->deleted_at !== null) {
            return false;
        }

        return true;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'revoked_at' => 'datetime',
            'deleted_at' => 'datetime',
            // Encrypted at rest by the framework's own cast: the column holds a TOTP
            // secret, and a database dump is the one artefact that outlives the
            // instance it came from. The recovery codes are hashes already, so they are
            // stored as they are.
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;
use Vakproef\Shared\Infrastructure\Account\IdentityRecord;

/**
 * One role of a person: the door that opens the admin panel.
 *
 * It lives in the shared schema, on its own guard (`admin`) and its own table: a learner
 * session is not an admin session. Framework plumbing, so it lives in App\ and not in a
 * bounded context: no domain rule is stored here.
 *
 * The password hash and the second factor are not here any more: they belong to the
 * *person* - one identity row that this role points at with `identity_id` - so somebody who
 * is both an admin and a trainee signs in once, with one password and one code, and both
 * doors open on the same answer. The address stays, because this door is looked up by it;
 * the identity holds the unique claim on it, and a write path sets both copies. What else
 * this row keeps is what the role needs: the name it shows, the language it chose, and
 * whether its access was revoked.
 *
 * Sanctum's trait is here for the token, not for a session: the JSON API signs nobody in
 * with a cookie, and a token is issued to this account by an operator who already has the
 * shell, which is what keeps the second factor in front of it.
 *
 * @property string|null $identity_id
 */
#[Fillable(['name', 'email', 'identity_id', 'locale', 'revoked_at', 'deleted_at'])]
#[Hidden(['password', 'remember_token'])]
final class AdminUser extends Authenticatable implements FilamentUser
{
    use HasApiTokens;

    protected $connection = 'shared';

    protected $table = 'admin_users';

    private ?IdentityRecord $resolvedIdentity = null;

    /**
     * The identity this role belongs to, read once per model instance.
     *
     * The panel's table, its forms and its guard all ask "which address is this?", and
     * none of them may pay for the answer twice in one render.
     */
    public function identity(): ?IdentityRecord
    {
        if ($this->resolvedIdentity !== null) {
            return $this->resolvedIdentity;
        }

        $id = $this->getAttribute('identity_id');

        return $this->resolvedIdentity = is_string($id) && $id !== ''
            ? IdentityRecord::query()->whereKey($id)->first()
            : null;
    }

    /**
     * The second factor, as the panel's columns and the one action that clears it read it.
     *
     * The row is the identity's, so an admin who is also a trainee shows the same answer
     * on both doors - which is the point: there is one authenticator per person.
     */
    public function getTwoFactorMethodAttribute(): ?string
    {
        $method = $this->identity()?->two_factor_method;

        return is_string($method) && $method !== '' ? $method : null;
    }

    /**
     * The hash a sign-in is checked against, kept on the identity and never on the role.
     */
    public function getAuthPassword(): string
    {
        return (string) $this->identity()?->password;
    }

    /**
     * The hash this account signs in with, read from the identity the role points at.
     *
     * Nothing of it is stored on the role row, and nothing may be written through it: a
     * write goes through the identity, so a person who holds both roles cannot end up with
     * two different passwords.
     */
    public function getPasswordAttribute(): ?string
    {
        $hash = $this->identity()?->password;

        return is_string($hash) && $hash !== '' ? $hash : null;
    }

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
            'revoked_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }
}

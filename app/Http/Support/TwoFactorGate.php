<?php

declare(strict_types=1);

namespace App\Http\Support;

use Illuminate\Http\Request;
use Vakproef\Shared\Domain\Account\Audience;

/**
 * The session keys of a sign-in that is halfway.
 *
 * One place, because five controllers and one middleware have to agree on them, and the
 * three sentences this file is responsible for are all about what is *not* here: no
 * secret, no code, no recovery code, no account object. The session holds which account
 * is halfway (an id and a door) and whether that account has passed its step. Everything
 * that could be worth stealing lives in the cache, keyed by the same id, so a stolen
 * session cookie is a claim to be halfway through a sign-in that still needs a factor.
 */
final class TwoFactorGate
{
    public const ACCOUNT = 'two_factor_account';

    public const AUDIENCE = 'two_factor_audience';

    public const PASSED = 'two_factor_passed';

    public const SWITCHING = 'two_factor_switching';

    /**
     * Mark this account as halfway through a sign-in.
     *
     * The pass goes with it: a session that answered the factor for somebody else (the
     * admin who cleared a colleague's factor, the trainee who signed in next in the same
     * browser) must not carry that answer across. One session, one account, one pass.
     */
    public static function remember(Request $request, Audience $audience, string $accountId): void
    {
        $request->session()->put([
            self::ACCOUNT => $accountId,
            self::AUDIENCE => $audience->value,
        ]);

        $request->session()->forget([self::PASSED, self::SWITCHING]);
    }

    public static function audience(Request $request): ?Audience
    {
        $value = $request->session()->get(self::AUDIENCE);

        return is_string($value) ? Audience::tryFrom($value) : null;
    }

    public static function accountId(Request $request): ?string
    {
        $value = $request->session()->get(self::ACCOUNT);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Whether *this* account, on *this* door, has passed.
     *
     * The id and the audience are part of the question on purpose: a boolean would make
     * an admin's answered factor answer a trainee's sign-in that happens to share the
     * same session cookie, which is one browser and two accounts.
     */
    public static function passed(Request $request, Audience $audience, string $accountId): bool
    {
        return $request->session()->get(self::PASSED) === true
            && $request->session()->get(self::ACCOUNT) === $accountId
            && $request->session()->get(self::AUDIENCE) === $audience->value;
    }

    public static function markPassed(Request $request, Audience $audience, string $accountId): void
    {
        $request->session()->put([
            self::PASSED => true,
            self::ACCOUNT => $accountId,
            self::AUDIENCE => $audience->value,
        ]);
    }

    public static function forget(Request $request): void
    {
        $request->session()->forget([self::ACCOUNT, self::AUDIENCE, self::PASSED, self::SWITCHING]);
    }

    public static function switching(Request $request): bool
    {
        return $request->session()->get(self::SWITCHING) === true;
    }

    public static function markSwitching(Request $request): void
    {
        $request->session()->put(self::SWITCHING, true);
    }

    public static function clearSwitching(Request $request): void
    {
        $request->session()->forget(self::SWITCHING);
    }

    public static function guard(Audience $audience): string
    {
        return $audience->isAdmin() ? 'admin' : 'trainee';
    }

    public static function loginRoute(Audience $audience): string
    {
        return $audience->isAdmin() ? 'filament.admin.auth.login' : 'login';
    }

    public static function homeRoute(Audience $audience): string
    {
        return $audience->isAdmin() ? 'filament.admin.pages.dashboard' : 'learner.courses.index';
    }
}

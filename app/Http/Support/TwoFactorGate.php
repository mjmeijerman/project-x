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
 * is halfway (an id and a door) and, per door, whether that door's account has passed its
 * step. Everything that could be worth stealing lives in the cache, keyed by the same id,
 * so a stolen session cookie is a claim to be halfway through a sign-in that still needs
 * a factor.
 */
final class TwoFactorGate
{
    public const ACCOUNT = 'two_factor_account';

    public const AUDIENCE = 'two_factor_audience';

    public const PASSED = 'two_factor_passed';

    public const SWITCHING = 'two_factor_switching';

    /**
     * Mark this account as halfway through a sign-in on this door.
     *
     * This door's pass goes with it: a session that answered the factor for somebody
     * else (the admin who cleared a colleague's factor, the trainee who signed in next
     * in the same browser) must not carry that answer across. The other door's pass is
     * the other tab's sign-in and stays where it is - the browser has two doors and one
     * cookie, and the second sign-in used to erase the first.
     */
    public static function remember(Request $request, Audience $audience, string $accountId): void
    {
        self::forget($request, $audience);

        $request->session()->put([
            self::ACCOUNT => $accountId,
            self::AUDIENCE => $audience->value,
        ]);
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
     * same session cookie, which is one browser and two accounts. And one flag for the
     * whole cookie would let the second sign-in erase the first, which is the ping-pong
     * this store exists to stop: so the answer is one slot per door, each holding the
     * single account id its pass belongs to.
     */
    public static function passed(Request $request, Audience $audience, string $accountId): bool
    {
        $passed = $request->session()->get(self::PASSED);

        // A session written before the pass had a slot per door still carries the old
        // shape: one flag and one account pair for the whole browser. It names one door
        // and one account, so it answers for that pair and for nothing else, and the
        // next pass on either door replaces it with the map.
        if (! is_array($passed)) {
            return $passed === true
                && $request->session()->get(self::ACCOUNT) === $accountId
                && $request->session()->get(self::AUDIENCE) === $audience->value;
        }

        return ($passed[$audience->value] ?? null) === $accountId;
    }

    public static function markPassed(Request $request, Audience $audience, string $accountId): void
    {
        $passed = $request->session()->get(self::PASSED);
        $passed = is_array($passed) ? $passed : [];

        // One slot, and the id in it: passing for another account on the same door
        // replaces the answer instead of adding a second one.
        $passed[$audience->value] = $accountId;

        $request->session()->put(self::PASSED, $passed);
    }

    /**
     * End one door's pass, and nothing else.
     *
     * The other door's slot - and the account it names - is another tab's sign-in: a
     * challenge here is not an answer about it.
     */
    public static function forget(Request $request, Audience $audience): void
    {
        $passed = $request->session()->get(self::PASSED);

        if (is_array($passed)) {
            if (array_key_exists($audience->value, $passed)) {
                unset($passed[$audience->value]);
                $request->session()->put(self::PASSED, $passed);
            }
        } elseif ($passed === true && $request->session()->get(self::AUDIENCE) === $audience->value) {
            $request->session()->forget(self::PASSED);
        }

        $request->session()->forget(self::SWITCHING);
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

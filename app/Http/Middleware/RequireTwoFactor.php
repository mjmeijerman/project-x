<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Support\TwoFactorGate;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\PendingTwoFactor;

/**
 * The gate in front of every page that shows an account something.
 *
 * A signed-in account that has not passed its second factor is not signed in as far as
 * this middleware is concerned: the guard is logged out, the session is regenerated and
 * the person is sent to the challenge page with a pending state the cache is holding.
 * That is what makes "no second factor, no session" true everywhere instead of only on
 * the login page - a password-reset link, an invitation acceptance and an impersonation
 * all end in a real session, and all of them are caught here.
 *
 * The door comes from the route (two-factor:admin or two-factor:trainee); the panel's
 * own list gets the admin default.
 */
final readonly class RequireTwoFactor
{
    public function __construct(private PendingTwoFactor $pending) {}

    public function handle(Request $request, Closure $next, string $guard = 'admin'): Response
    {
        if (! Auth::guard($guard)->check()) {
            return $next($request);
        }

        // A borrowed learner session is not a sign-in: the admin already passed their
        // own factor, and the banner says whose eyes these are. Asking for the trainee's
        // code here would make "inloggen als" impossible for the person who supports them.
        if ($guard === 'trainee' && $request->session()->has('impersonator_id')) {
            return $next($request);
        }

        $audience = $guard === 'trainee' ? Audience::Trainee : Audience::Admin;
        $accountId = (string) Auth::guard($guard)->id();

        if (TwoFactorGate::passed($request, $audience, $accountId)) {
            return $next($request);
        }

        // Out of the session before the redirect: from here on the cookie is a claim to
        // be halfway, and the claim is only worth something with the factor.
        Auth::guard($guard)->logout();
        $request->session()->regenerate();

        TwoFactorGate::forget($request, $audience);
        TwoFactorGate::remember($request, $audience, $accountId);
        $this->pending->start($audience, $accountId, new \DateTimeImmutable('now', new \DateTimeZone('UTC')));

        // guest(), not route(): the page the person was reaching for is kept, and the
        // challenge hands it back once the code is in.
        return redirect()->guest(route('two_factor.show'));
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Support\TwoFactorGate;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\TwoFactorAccounts;

/**
 * Signing in as a trainee.
 *
 * Three properties, and each has a test: the session key changes on the way in and is
 * thrown away on the way out, the attempts are counted per address and per ip, and the
 * answer to a wrong password is the same sentence whether or not the address exists.
 *
 * This is framework plumbing, not a domain write: a login changes a session, not an
 * aggregate, so nothing here dispatches an event.
 */
final readonly class TraineeLoginController
{
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 60;

    public function __construct(
        private Redirector $redirects,
        private TwoFactorAccounts $factors,
    ) {}

    public function show(): View
    {
        return view('auth.trainee-login');
    }

    public function store(TraineeLoginRequest $request): RedirectResponse
    {
        /** @var array{email: string, password: string} $input */
        $input = $request->validated();

        // Two budgets, because they stop different things (PW-06). The key below is one
        // address and one ip: it stops a slow typist from guessing at one account, and it
        // says nothing at all about a machine that names a different account every try.
        // The address key is that spray: five wrong passwords from one ip, whatever names
        // they used, and the ip waits its minute - while the neighbour's ip is untouched.
        $key = $this->throttleKey($request, $input['email']);
        $addressKey = $this->addressKey($request);

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS) || RateLimiter::tooManyAttempts($addressKey, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'email' => __('trainee.login.throttle', [
                    'seconds' => max(RateLimiter::availableIn($key), RateLimiter::availableIn($addressKey)),
                ]),
            ]);
        }

        // The password is checked without opening a session: attempt() would sign in,
        // and a signed-in session is what the second factor stands in front of.
        // once() answers the same question and remembers the account for this request
        // only, so nothing is written to the session before the code is in.
        $guard = Auth::guard('trainee');

        if (! $guard->once($input)) {
            RateLimiter::hit($key, self::DECAY_SECONDS);
            RateLimiter::hit($addressKey, self::DECAY_SECONDS);

            throw ValidationException::withMessages(['email' => __('trainee.login.failed')]);
        }

        // Only the per-address budget is cleared: the right password proves who this is,
        // not that the machine it came from has not been spraying. Clearing both would let
        // one valid account reset the ip's spent budget whenever it liked.
        RateLimiter::clear($key);

        // A new session id on the way in: a token fixed before the login cannot be
        // replayed after it.
        $request->session()->regenerate();

        $accountId = (string) $guard->id();

        // once() remembered the account for this request so the id could be read; the
        // guard lets go of it again, because from here on the only thing that may open a
        // session is the code on the next page.
        $guard->forgetUser();
        TwoFactorGate::remember($request, Audience::Trainee, $accountId);

        // No factor yet: the first sign-in is the enrolment, and the page says so before
        // it asks for anything.
        if ($this->factors->state(Audience::Trainee, $accountId) === null) {
            return $this->redirects->route('two_factor.enrol.choose');
        }

        // The page they were reaching for stays in the session (url.intended) and the
        // challenge hands it back; the redirect itself goes to the factor, never past it.
        return $this->redirects->route('two_factor.show');
    }

    public function destroy(Request $request): RedirectResponse
    {
        // Logging out of a borrowed session is the way back to the panel, and it is
        // recorded like every other end of an impersonation: one path, one audit row.
        //
        // 307, because the exit is a POST now (PW-04): the browser has to replay this
        // request as one, with the token it already sent, instead of downgrading it to a
        // GET the panel would answer with 405. The session is not touched in between, so
        // the token is still this session's.
        if ($request->session()->has('impersonator_id')) {
            return $this->redirects->to(route('admin.impersonate.stop'), 307);
        }

        Auth::guard('trainee')->logout();

        // This door's pass goes with this door's login, so the next sign-in is challenged
        // again. The whole session is not thrown away: the panel tab in the same browser
        // is another door's sign-in, and a trainee asking to leave must not sign the
        // admin out. A new id under the same cookie keeps a fixed token worthless.
        TwoFactorGate::forget($request, Audience::Trainee);

        $request->session()->regenerate();
        $request->session()->regenerateToken();

        // The front door, not the login page: signing out is the end of the visit, and
        // the page a person lands on is the product's public one.
        return $this->redirects->to('/');
    }

    private function throttleKey(Request $request, string $email): string
    {
        return 'trainee-login:'.Str::transliterate(Str::lower($email)).'|'.$request->ip();
    }

    /**
     * The address alone: one budget shared by every account this ip names.
     */
    private function addressKey(Request $request): string
    {
        return 'trainee-login-ip:'.$request->ip();
    }
}

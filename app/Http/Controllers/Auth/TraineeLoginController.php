<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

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

    public function __construct(private Redirector $redirects) {}

    public function show(): View
    {
        return view('auth.trainee-login');
    }

    public function store(TraineeLoginRequest $request): RedirectResponse
    {
        /** @var array{email: string, password: string} $input */
        $input = $request->validated();

        $key = $this->throttleKey($request, $input['email']);

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'email' => __('trainee.login.throttle', ['seconds' => RateLimiter::availableIn($key)]),
            ]);
        }

        if (! Auth::guard('trainee')->attempt($input, false)) {
            RateLimiter::hit($key, self::DECAY_SECONDS);

            throw ValidationException::withMessages(['email' => __('trainee.login.failed')]);
        }

        RateLimiter::clear($key);

        // A new session id on the way in: a token fixed before the login cannot be
        // replayed after it.
        $request->session()->regenerate();

        return $this->redirects->intended(route('learner.courses.index'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        // Logging out of a borrowed session is the way back to the panel, and it is
        // recorded like every other end of an impersonation: one path, one audit row.
        if ($request->session()->has('impersonator_id')) {
            return $this->redirects->to(route('admin.impersonate.stop'));
        }

        Auth::guard('trainee')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->redirects->route('login');
    }

    private function throttleKey(Request $request, string $email): string
    {
        return 'trainee-login:'.Str::transliterate(Str::lower($email)).'|'.$request->ip();
    }
}

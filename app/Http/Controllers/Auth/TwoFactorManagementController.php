<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Support\TwoFactorGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Vakproef\Shared\Application\Account\TwoFactorChallenge;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\PendingTwoFactor;

/**
 * Switching the method, from inside a session that already passed the factor.
 *
 * The order matters and it is the specification's: prove the factor you have, and only
 * then choose a new one. Without that first step, a borrowed browser would be enough to
 * point somebody's second factor at a mailbox the borrower reads.
 *
 * The switch itself is the enrolment flow with a flag in the session, so there is one
 * page that chooses a method and one page that confirms it - the difference is which
 * intent event the confirmation dispatches, and the command behind that event is the
 * one that also ends the previous factor.
 */
final class TwoFactorManagementController
{
    public function __construct(
        private readonly PendingTwoFactor $pending,
        private readonly TwoFactorChallenge $challenge,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        $audience = $this->audience();

        if ($audience === null) {
            return redirect()->route('login');
        }

        $accountId = (string) Auth::guard(TwoFactorGate::guard($audience))->id();

        return view('auth.two-factor-manage', [
            'audience' => $audience,
            'accountId' => $accountId,
        ]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:20']]);

        $audience = $this->audience();

        if ($audience === null) {
            return redirect()->route('login');
        }

        $guard = TwoFactorGate::guard($audience);
        $accountId = (string) Auth::guard($guard)->id();
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        // A pending state of its own, so the check has the same attempt counter and the
        // same log line as the sign-in path: a switch is a confirmation, not a shortcut.
        $pending = $this->pending->start($audience, $accountId, $now);
        $code = (string) preg_replace('/\s+/', '', (string) $request->input('code'));
        $outcome = $this->challenge->verify($pending, $code, $now);

        if (! $outcome->passed) {
            return redirect()->route('two_factor.manage')->withErrors(['code' => __('two_factor.challenge.failed')]);
        }

        $this->pending->end($audience, $accountId);
        TwoFactorGate::markSwitching($request);

        return redirect()->route('two_factor.enrol.choose');
    }

    private function audience(): ?Audience
    {
        if (Auth::guard('admin')->check()) {
            return Audience::Admin;
        }

        return Auth::guard('trainee')->check() ? Audience::Trainee : null;
    }
}

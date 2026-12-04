<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Support\TwoFactorGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Vakproef\Shared\Application\Account\TwoFactorChallenge;
use Vakproef\Shared\Application\Account\TwoFactorEnrolment;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\PendingTwoFactor;
use Vakproef\Shared\Domain\Account\PendingTwoFactorState;
use Vakproef\Shared\Domain\Account\TwoFactorAccounts;
use Vakproef\Shared\Domain\Account\TwoFactorMethod;
use Vakproef\Shared\Domain\Event\AdminTwoFactorClearRequested;
use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Domain\Event\TraineeTwoFactorClearRequested;

/**
 * Step two, for either door.
 *
 * The password step already happened somewhere else (the panel's login page, the
 * learner's, a reset link, an invitation), so this controller only ever talks to an
 * account the session has already claimed and the cache already has a pending state
 * for. It signs an account in exactly once, at the bottom of a passed verification, and
 * never before.
 *
 * Every refusal is one sentence: wrong code, expired code, used recovery code and an
 * account with no factor look the same to the browser, and only the log line differs.
 */
final class TwoFactorChallengeController
{
    public function __construct(
        private readonly PendingTwoFactor $pending,
        private readonly TwoFactorChallenge $challenge,
        private readonly TwoFactorEnrolment $enrolment,
        private readonly TwoFactorAccounts $factors,
        private readonly EventDispatcher $events,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        $audience = TwoFactorGate::audience($request);
        $accountId = TwoFactorGate::accountId($request);

        if ($audience === null || $accountId === null) {
            return $this->toLogin($audience);
        }

        $pending = $this->pendingState($request, $audience, $accountId);
        $state = $this->challenge->state($pending);

        // An account without a factor enrols before it types anything: the same page it
        // would have reached from the panel's first sign-in.
        if ($state === null) {
            return redirect()->route('two_factor.enrol.choose');
        }

        // Drawn once per sign-in and again after a wrong guess; the service decides
        // whether a mail leaves, so a page that is redrawn does not spend the limit.
        $mailed = $this->challenge->sendCode($pending, $this->now());

        return view('auth.two-factor-challenge', [
            'audience' => $audience,
            'method' => $state->method,
            'email' => $this->factors->addressOf($audience, $accountId),
            'attempts' => $pending->failedAttempts(),
            'mailWarns' => $mailed->warns(),
        ]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:20']]);

        $session = $this->session($request);

        if ($session === null) {
            return $this->toLogin(null);
        }

        [$audience, $accountId] = $session;

        $pending = $this->pendingState($request, $audience, $accountId);
        $code = (string) preg_replace('/\s+/', '', (string) $request->input('code'));

        $outcome = $this->challenge->verify($pending, $code, $this->now());

        if ($outcome->passed) {
            return $this->signIn($request, $audience, $accountId);
        }

        return $this->refused($request, $pending);
    }

    public function showRecovery(Request $request): View|RedirectResponse
    {
        $session = $this->session($request);

        if ($session === null) {
            return $this->toLogin(null);
        }

        return view('auth.two-factor-recovery', ['audience' => $session[0]]);
    }

    public function recover(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:20']]);

        $session = $this->session($request);

        if ($session === null) {
            return $this->toLogin(null);
        }

        [$audience, $accountId] = $session;

        $pending = $this->pendingState($request, $audience, $accountId);
        $outcome = $this->challenge->recover($pending, (string) $request->input('code'), $this->now());

        if (! $outcome->passed) {
            return $this->refused($request, $pending);
        }

        // A recovery code signs a person in and costs the factor: it is the one path in
        // for a stolen phone and a lost list of codes, so it must not stay a path in.
        $this->dispatchClear($audience, $accountId, $accountId, 'recovery_code_used');
        $this->enrolment->forget($audience, $accountId);
        $this->pending->end($audience, $accountId);
        TwoFactorGate::forget($request, $audience);
        TwoFactorGate::remember($request, $audience, $accountId);

        return redirect()->route('two_factor.enrol.choose')
            ->with('status', __('two_factor.recovery.enrolled_again'));
    }

    /**
     * Ask for a new mailed code: a person who waited too long is not locked out of their
     * own account, and the send limit is what keeps the mailbox from being flooded.
     */
    public function resend(Request $request): RedirectResponse
    {
        $session = $this->session($request);

        if ($session === null) {
            return $this->toLogin(null);
        }

        [$audience, $accountId] = $session;
        $start = $this->enrolment->begin($audience, $accountId, TwoFactorMethod::Email, $this->now());

        return redirect()->route('two_factor.show')
            ->with('status', $start->mailed ? __('two_factor.challenge.resent') : __('two_factor.challenge.resend_limit'));
    }

    /**
     * The pending state, started if the cache lost it. Losing it is not a refusal: the
     * session still claims a real account, and the next request may make a new one.
     */
    private function pendingState(Request $request, Audience $audience, string $accountId): PendingTwoFactorState
    {
        return $this->pending->find($audience, $accountId)
            ?? $this->pending->start($audience, $accountId, $this->now());
    }

    /**
     * @return array{0: Audience, 1: string}|null
     */
    private function session(Request $request): ?array
    {
        $audience = TwoFactorGate::audience($request);
        $accountId = TwoFactorGate::accountId($request);

        return $audience === null || $accountId === null ? null : [$audience, $accountId];
    }

    private function signIn(Request $request, Audience $audience, string $accountId): RedirectResponse
    {
        $this->pending->end($audience, $accountId);
        TwoFactorGate::markPassed($request, $audience, $accountId);

        Auth::guard(TwoFactorGate::guard($audience))->loginUsingId($accountId);
        $request->session()->regenerate();

        return redirect()->intended(route(TwoFactorGate::homeRoute($audience)));
    }

    private function refused(Request $request, PendingTwoFactorState $pending): RedirectResponse
    {
        $exhausted = $pending->failedAttempts() + 1 >= PendingTwoFactor::MAX_ATTEMPTS;

        return redirect()->route('two_factor.show')->withErrors([
            'code' => $exhausted ? __('two_factor.challenge.too_many') : __('two_factor.challenge.failed'),
        ]);
    }

    private function dispatchClear(Audience $audience, string $accountId, string $actorId, string $reason): void
    {
        $now = $this->now();

        // One intent event, on the repo's write path, and the door decides which one:
        // a command never crosses a context, but an event names the account it is about.
        if ($audience->isAdmin()) {
            $this->events->dispatch(new AdminTwoFactorClearRequested(Id::generate(), $now, $accountId, $actorId, $reason));

            return;
        }

        $this->events->dispatch(new TraineeTwoFactorClearRequested(Id::generate(), $now, $accountId, $actorId, $reason));
    }

    private function toLogin(?Audience $audience): RedirectResponse
    {
        return redirect()->route(TwoFactorGate::loginRoute($audience ?? Audience::Admin));
    }

    private function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Support\TwoFactorGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Vakproef\Shared\Application\Account\TwoFactorChallenge;
use Vakproef\Shared\Application\Account\TwoFactorEnrolment;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\EmailCodes;
use Vakproef\Shared\Domain\Account\TotpVerifier;
use Vakproef\Shared\Domain\Account\TwoFactorAccounts;
use Vakproef\Shared\Domain\Account\TwoFactorMethod;
use Vakproef\Shared\Domain\Event\AdminTwoFactorEnrolmentRequested;
use Vakproef\Shared\Domain\Event\AdminTwoFactorMethodChangeRequested;
use Vakproef\Shared\Domain\Id;
use Vakproef\Shared\Infrastructure\Account\QrCodeSvg;
use Vakproef\Trainee\Domain\Event\TraineeTwoFactorEnrolmentRequested;
use Vakproef\Trainee\Domain\Event\TraineeTwoFactorMethodChangeRequested;

/**
 * Choosing a second factor, and the one moment a person sees their recovery codes.
 *
 * The page order is the specification's: choose, prove, keep the codes. Proving is a
 * query - a TOTP code against a secret nobody has confirmed yet, or the mailed code
 * against the cache entry that issued it - and only the confirmed step writes, through
 * one intent event. That is why nothing here updates a column.
 *
 * The ten codes are rendered from the response that confirmed the factor and are gone
 * from the process afterwards: the row keeps hashes, the page keeps nothing.
 */
final class TwoFactorEnrolmentController
{
    public function __construct(
        private readonly TwoFactorEnrolment $enrolment,
        private readonly TwoFactorChallenge $challenge,
        private readonly EmailCodes $codes,
        private readonly TwoFactorAccounts $factors,
        private readonly QrCodeSvg $qr,
        private readonly TotpVerifier $totp,
        private readonly EventDispatcher $events,
    ) {}

    public function choose(Request $request): View|RedirectResponse
    {
        $session = $this->session($request);

        if ($session === null) {
            return $this->toLogin();
        }

        return view('auth.two-factor-choose', [
            'audience' => $session[0],
            'switching' => TwoFactorGate::switching($request),
        ]);
    }

    public function startApp(Request $request): RedirectResponse
    {
        $session = $this->session($request);

        if ($session === null) {
            return $this->toLogin();
        }

        $this->enrolment->begin($session[0], $session[1], TwoFactorMethod::App, $this->now());

        return redirect()->route('two_factor.enrol.app.show');
    }

    public function showApp(Request $request): View|RedirectResponse
    {
        $session = $this->session($request);

        if ($session === null) {
            return $this->toLogin();
        }

        $pending = $this->enrolment->pending($session[0], $session[1]);

        if ($pending === null || $pending->method !== TwoFactorMethod::App || $pending->secret === null) {
            return redirect()->route('two_factor.enrol.choose');
        }

        return view('auth.two-factor-app', [
            'audience' => $session[0],
            'secret' => TotpVerifier::groupSecret($pending->secret),
            'switching' => TwoFactorGate::switching($request),
        ]);
    }

    /**
     * The QR code as an image, drawn on the server from the secret the cache is holding
     * for this session's account. No secret in the URL, so the image cannot be asked for
     * by somebody who guessed an id.
     */
    public function qr(Request $request): Response|RedirectResponse
    {
        $session = $this->session($request);

        if ($session === null) {
            return $this->toLogin();
        }

        $pending = $this->enrolment->pending($session[0], $session[1]);

        if ($pending === null || $pending->secret === null) {
            return redirect()->route('two_factor.enrol.choose');
        }

        $address = $this->factors->addressOf($session[0], $session[1]) ?? '';

        return response($this->qr->render($this->totp->provisioningUri($pending->secret, $address, (string) config('app.name'))), 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function startEmail(Request $request): RedirectResponse
    {
        $session = $this->session($request);

        if ($session === null) {
            return $this->toLogin();
        }

        $start = $this->enrolment->begin($session[0], $session[1], TwoFactorMethod::Email, $this->now());

        return redirect()->route('two_factor.enrol.email.show')
            ->with('status', $start->mailed ? __('two_factor.enrol.email_sent') : __('two_factor.challenge.resend_limit'));
    }

    public function showEmail(Request $request): View|RedirectResponse
    {
        $session = $this->session($request);

        if ($session === null) {
            return $this->toLogin();
        }

        $pending = $this->enrolment->pending($session[0], $session[1]);

        if ($pending === null || $pending->method !== TwoFactorMethod::Email) {
            return redirect()->route('two_factor.enrol.choose');
        }

        return view('auth.two-factor-email', [
            'audience' => $session[0],
            'email' => $this->factors->addressOf($session[0], $session[1]),
            'switching' => TwoFactorGate::switching($request),
        ]);
    }

    /**
     * The one write of the whole enrolment: the code proved the method, so the factor
     * goes on the row through the intent event and the command behind it.
     */
    public function confirm(Request $request): View|RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:20']]);

        $session = $this->session($request);

        if ($session === null) {
            return $this->toLogin();
        }

        [$audience, $accountId] = $session;
        $pending = $this->enrolment->pending($audience, $accountId);

        if ($pending === null) {
            return redirect()->route('two_factor.enrol.choose');
        }

        $now = $this->now();
        $code = (string) preg_replace('/\s+/', '', (string) $request->input('code'));

        if (! $this->proved($audience, $accountId, $pending->method, $pending->secret, $code, $now)) {
            return redirect()
                ->route($pending->method === TwoFactorMethod::Email ? 'two_factor.enrol.email.show' : 'two_factor.enrol.app.show')
                ->withErrors(['code' => __('two_factor.enrol.wrong_code')]);
        }

        $minted = $this->enrolment->mintRecoveryCodes();
        $switching = TwoFactorGate::switching($request);

        $this->dispatchIntent($audience, $accountId, $pending->method, $pending->secret, $minted['hashes'], $switching, $now);

        $this->enrolment->forget($audience, $accountId);
        TwoFactorGate::clearSwitching($request);

        return view('auth.two-factor-codes', [
            'audience' => $audience,
            'codes' => $minted['plain'],
        ]);
    }

    /**
     * "I have written them down": the end of the enrolment and of the sign-in, in that
     * order. Signing in here and not earlier is what keeps "no factor, no session" true
     * for the enrolment itself.
     */
    public function finish(Request $request): RedirectResponse
    {
        $session = $this->session($request);

        if ($session === null) {
            return $this->toLogin();
        }

        [$audience, $accountId] = $session;

        $this->codes->forget($audience, $accountId);
        TwoFactorGate::markPassed($request, $audience, $accountId);

        Auth::guard(TwoFactorGate::guard($audience))->loginUsingId($accountId);
        $request->session()->regenerate();

        return redirect()->route(TwoFactorGate::homeRoute($audience));
    }

    private function proved(Audience $audience, string $accountId, TwoFactorMethod $method, ?string $secret, string $code, \DateTimeImmutable $now): bool
    {
        if ($method === TwoFactorMethod::App) {
            return $secret !== null && $this->challenge->confirmsTotp($secret, $code, $now);
        }

        return $this->codes->verify($audience, $accountId, $code, $now)->accepted();
    }

    /**
     * @param  list<string>  $hashes
     */
    private function dispatchIntent(
        Audience $audience,
        string $accountId,
        TwoFactorMethod $method,
        ?string $secret,
        array $hashes,
        bool $switching,
        \DateTimeImmutable $now,
    ): void {
        $id = Id::generate();

        if ($audience->isAdmin()) {
            if ($switching) {
                $this->events->dispatch(new AdminTwoFactorMethodChangeRequested($id, $now, $accountId, $method, $secret, $now, $hashes));

                return;
            }

            $this->events->dispatch(new AdminTwoFactorEnrolmentRequested($id, $now, $accountId, $method, $secret, $now, $hashes));

            return;
        }

        if ($switching) {
            $this->events->dispatch(new TraineeTwoFactorMethodChangeRequested($id, $now, $accountId, $method, $secret, $now, $hashes));

            return;
        }

        $this->events->dispatch(new TraineeTwoFactorEnrolmentRequested($id, $now, $accountId, $method, $secret, $now, $hashes));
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

    private function toLogin(): RedirectResponse
    {
        return redirect()->route(TwoFactorGate::loginRoute(Audience::Trainee));
    }

    private function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
}

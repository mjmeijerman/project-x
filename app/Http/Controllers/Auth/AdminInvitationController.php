<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Support\Accounts;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Account\AccountToken;
use Vakproef\Shared\Domain\Account\AccountTokens;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\IssuedToken;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Event\AdminPasswordSetRequested;
use Vakproef\Shared\Domain\Id;

/**
 * The page behind "Nieuwe beheerder": the token is the invitation, and choosing a
 * password here is the only thing that makes the account usable.
 *
 * A link that was already answered, that expired, or that was issued for a learner is
 * refused with one sentence and a way to ask for a new one.
 */
final readonly class AdminInvitationController
{
    public function __construct(
        private AccountTokens $tokens,
        private Accounts $accounts,
        private EventDispatcher $events,
        private Hasher $hasher,
        private Clock $clock,
    ) {}

    public function show(string $token): View
    {
        return $this->usable($token) === null
            ? view('admin.invitation.problem')
            : view('admin.invitation.choose', ['token' => $token]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $data = $request->validate([
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        $issued = $this->usable($token);

        if ($issued === null || ! $issued->audience->isAdmin()) {
            return redirect()->route('admin.invitation.problem');
        }

        $admin = $this->accounts->adminByEmail($issued->email);

        if ($admin === null) {
            return redirect()->route('admin.invitation.problem');
        }

        $now = $this->clock->now();

        $this->events->dispatch(new AdminPasswordSetRequested(
            Id::generate(),
            $now,
            $admin->id,
            $this->hasher->make((string) $data['password']),
        ));

        $this->tokens->consume(AccountToken::hashOf($token), $now);

        // The link proved the address and the person chose the password in this request,
        // so the panel opens instead of asking for it again. The admin guard, never the
        // trainee's, and a fresh session id: the token that was fixed before this call is
        // not the one the panel runs on.
        Auth::guard('admin')->loginUsingId($admin->id);
        $request->session()->regenerate();

        return redirect()
            ->route('filament.admin.pages.dashboard')
            ->with('status', __('admin.set.done'));
    }

    private function usable(string $token): ?IssuedToken
    {
        $issued = $this->tokens->find(AccountToken::hashOf($token));

        return $issued !== null && $issued->audience === Audience::Admin && $issued->isUsableAt($this->clock->now())
            ? $issued
            : null;
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Support\OtherSessions;
use App\Support\Accounts;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Account\AccountToken;
use Vakproef\Shared\Domain\Account\AccountTokens;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Event\AdminPasswordSetRequested;
use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Domain\Event\TraineePasswordResetRequested;

/**
 * The page a reset link opens, for either door.
 *
 * It verifies the link, hashes the chosen password, dispatches exactly one intent for the
 * account that owns the address, and only then burns the link. A wrong or expired link
 * is a page that says so and offers a new one, never an error and never a hint about
 * whose link it was.
 */
final readonly class RestorePasswordController
{
    public function __construct(
        private AccountTokens $tokens,
        private Accounts $accounts,
        private EventDispatcher $events,
        private Hasher $hasher,
        private Clock $clock,
        private OtherSessions $others,
    ) {}

    public function show(string $token): View
    {
        $issued = $this->tokens->find(AccountToken::hashOf($token));

        if ($issued === null || ! $issued->isUsableAt($this->clock->now())) {
            return view('auth.password.problem');
        }

        return view('auth.password.restore', ['token' => $token]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $data = $request->validate([
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        $now = $this->clock->now();
        $issued = $this->tokens->find(AccountToken::hashOf($token));

        if ($issued === null || ! $issued->isUsableAt($now)) {
            return redirect()->route('password.request.show')->with('status', __('admin.reset.problem'));
        }

        $target = $this->accounts->find($issued->email);

        if ($target === null) {
            return redirect()->route('password.request.show')->with('status', __('admin.reset.problem'));
        }

        $hash = $this->hasher->make((string) $data['password']);

        if ($target->audience->isAdmin()) {
            $this->events->dispatch(new AdminPasswordSetRequested(Id::generate(), $now, $target->id, $hash));
        } else {
            $this->events->dispatch(new TraineePasswordResetRequested(Id::generate(), $now, Id::fromString($target->id), $hash));
        }

        $this->tokens->consume(AccountToken::hashOf($token), $now);

        // Everybody else's session ends here, on this door only: a reset is what a person
        // does when somebody may have had their password, and a session that outlives it
        // is the hole the reset was opened for. The session that made the change keeps its
        // place, so a person who was signed in on this device is not signed out by their
        // own recovery - and the other door of the same browser is untouched.
        $this->others->endFor($target->audience, $target->id, $request->session()->getId());

        return redirect()
            ->route($target->audience === Audience::Admin ? 'filament.admin.auth.login' : 'login')
            ->with('status', __('admin.reset.done'));
    }
}

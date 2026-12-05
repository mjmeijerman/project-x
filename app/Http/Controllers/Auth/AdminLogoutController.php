<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Support\TwoFactorGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Auth;
use Vakproef\Shared\Domain\Account\Audience;

/**
 * The administrator's way out.
 *
 * The panel's own logout answers with the login page, which reads like a punished exit:
 * the person is asked to prove themselves again at the moment they asked to leave. This
 * one ends at the front door, the product's public page, like the learner's does.
 *
 * The panel's controller also throws the whole session away, and one browser holds both
 * doors: an admin signing out of the panel would sign the trainee tab out with it. So
 * this ends the admin's own login and the admin door's second-factor pass, and leaves
 * the other door's sign-in exactly where it was - the per-door rule from the two-tabs
 * work, kept on the way out as well as on the way in.
 *
 * `POST /admin/logout` and the route name are Filament's own: the topbar's logout form
 * posts to this URL, so the panel keeps its button and changes only where it lands.
 */
final readonly class AdminLogoutController
{
    public function __construct(private Redirector $redirects) {}

    public function __invoke(Request $request): RedirectResponse
    {
        Auth::guard('admin')->logout();

        TwoFactorGate::forget($request, Audience::Admin);

        // A new session id with the same cookie: this door's login is gone and a token
        // fixed before it cannot be replayed after it, while the other door's keys stay.
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return $this->redirects->to('/');
    }
}

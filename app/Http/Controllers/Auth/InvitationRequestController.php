<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use Illuminate\View\View;

/**
 * The page behind the front door's one action: "Aanmelden met je uitnodiging".
 *
 * It exists because the alternative was a lie. The landing page used to point at a course
 * page that answers 302 to /login, and at a sign-in form that says "an invitation arrives by
 * mail" without saying how to get one after it expired. This page says how the invitation
 * arrives and carries the same resend form the expired-link page carries, so a visitor never
 * reaches a dead end.
 *
 * Read-only: it dispatches nothing. The form on it posts to the resend route, which is where
 * the write path starts.
 */
final readonly class InvitationRequestController
{
    public function show(): View
    {
        return view('auth.invitation-request');
    }
}

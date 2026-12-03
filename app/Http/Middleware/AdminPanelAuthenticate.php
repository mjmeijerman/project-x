<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Filament\Http\Middleware\Authenticate;
use Illuminate\Http\Request;

/**
 * The panel's guard, with one extra answer: a signed-in trainee gets 403.
 *
 * Filament treats "not signed in to the admin guard" as "show me the login form", which
 * is right for a stranger and wrong for a trainee: they have a session, it is just not
 * this panel's session, and a login page they can never pass is a door pretending to be
 * open. Extending Filament's own middleware keeps the check in the one place the panel
 * already asks "who is this?", rather than beside it in a second opinion that the
 * middleware ordering can move.
 */
final class AdminPanelAuthenticate extends Authenticate
{
    /**
     * @param  Request  $request
     * @param  list<string|null>  $guards
     */
    protected function unauthenticated($request, array $guards): void
    {
        abort_if(auth('trainee')->check(), 403);

        parent::unauthenticated($request, $guards);
    }
}

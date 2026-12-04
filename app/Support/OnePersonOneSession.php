<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AdminUser;
use App\Models\TraineeUser;
use Illuminate\Auth\Events\Login;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Session\Session;
use Illuminate\Session\SessionManager;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\Identities;

/**
 * One sign-in opens both doors, because the person behind them is one person.
 *
 * Somebody who teaches and also follows a course has an admin role and a learner role. The
 * password they typed is the identity's - there is one - so asking them again on the other
 * door would be asking for the same secret twice, which is how people end up keeping a
 * second, weaker one. Signing in therefore signs the person in everywhere they hold an
 * active role.
 *
 * What this does *not* do is skip a second factor: each door still runs its own challenge
 * on its own first request, so a code is proven where it is used. What it saves is the
 * password, and the "who am I" that follows from it.
 *
 * Lives in `app/` because it is glue between two guards and neither bounded context may
 * know the other's guard exists. It stays quiet during impersonation: a borrowed learner
 * session is the learner's, not a second sign-in for the admin who borrowed it.
 */
final readonly class OnePersonOneSession
{
    public function __construct(private Identities $identities) {}

    public function handle(Login $event): void
    {
        $account = $event->user;

        if (! $account instanceof AdminUser && ! $account instanceof TraineeUser) {
            return;
        }

        // `session()` hands back the manager until something asks it for a store, so the
        // store is asked for here: a sign-in with no session to write is a sign-in nothing
        // can remember.
        $session = session();

        if ($session instanceof SessionManager) {
            $session = $session->driver();
        }

        if (! $session instanceof Session || $session->has('impersonator_id')) {
            return;
        }

        $identityId = $account->getAttribute('identity_id');

        if (! is_string($identityId) || $identityId === '') {
            return;
        }

        $audiences = $this->identities->audiences($identityId);

        if ($account instanceof TraineeUser && in_array(Audience::Admin, $audiences, true)) {
            $this->signIn('admin', AdminUser::query()->where('identity_id', $identityId)->first());
        }

        if ($account instanceof AdminUser && in_array(Audience::Trainee, $audiences, true)) {
            $this->signIn('trainee', TraineeUser::query()->where('identity_id', $identityId)->first());
        }
    }

    /**
     * `login()` on the guard, not `loginUsingId()`: the row is resolved here, so no second
     * lookup can disagree with it. A door that is already open stays open: the session is
     * the person's, not ours to replace.
     */
    private function signIn(string $guard, AdminUser|TraineeUser|null $account): void
    {
        if ($account === null) {
            return;
        }

        $door = auth($guard);

        if (! $door instanceof StatefulGuard || $door->check()) {
            return;
        }

        $door->login($account);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Models\AdminUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Event\AdminImpersonationRequested;
use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Domain\TraineeRepository;

/**
 * "Inloggen als": borrow a learner's session, and give it back.
 *
 * The admin session is never dropped - the session carries the impersonator's id - so
 * the way back is one click and never a password. The trainee guard is regenerated on
 * both ends, a stale id in the URL answers 404, and the panel itself refuses while the
 * banner is up (AdminUser::canAccessPanel), which is what keeps /admin from being a
 * door out of the borrowed session.
 */
final readonly class ImpersonationController
{
    private const ADMIN_GUARD = 'admin';

    public function __construct(
        private TraineeRepository $trainees,
        private EventDispatcher $events,
        private Clock $clock,
    ) {}

    public function start(Request $request, string $trainee): RedirectResponse
    {
        $admin = $this->currentAdmin($request);
        $learner = $this->trainees->get(Id::fromString($trainee));

        abort_if($learner === null, 404);

        Auth::guard('trainee')->loginUsingId($trainee);

        $request->session()->put('impersonator_id', (string) $admin->getKey());
        $request->session()->regenerate();

        $this->events->dispatch(new AdminImpersonationRequested(
            Id::generate(),
            $this->clock->now(),
            (string) $admin->getKey(),
            $trainee,
            false,
        ));

        return redirect()->route('learner.courses.index');
    }

    public function stop(Request $request): RedirectResponse
    {
        $adminId = (string) $request->session()->get('impersonator_id', '');
        $traineeId = (string) ($request->user('trainee')?->getAuthIdentifier() ?? '');

        if ($adminId !== '') {
            $this->events->dispatch(new AdminImpersonationRequested(
                Id::generate(),
                $this->clock->now(),
                $adminId,
                $traineeId,
                true,
            ));
        }

        Auth::guard('trainee')->logout();

        $request->session()->forget('impersonator_id');
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect('/admin');
    }

    private function currentAdmin(Request $request): AdminUser
    {
        $admin = $request->user(self::ADMIN_GUARD);

        abort_unless($admin instanceof AdminUser, 403);

        return $admin;
    }
}

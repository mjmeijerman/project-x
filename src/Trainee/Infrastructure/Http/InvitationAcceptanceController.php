<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Infrastructure\Http;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Auth;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\DomainErrorPresenter;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Exception\DomainRuleViolation;
use Vakproef\Shared\Domain\Exception\MissingResource;
use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Application\Query\FindInvitation;
use Vakproef\Trainee\Application\Query\InvitationView;
use Vakproef\Trainee\Domain\Event\InvitationAcceptanceRequested;
use Vakproef\Trainee\Domain\InvitationToken;

/**
 * The page a link opens, and the one write behind it.
 *
 * A link that no longer works gets a sentence and a way to ask for a new one, never a
 * stack trace and never a different sentence for "expired" than for "already used":
 * the difference tells a stranger who holds the mail what happened to somebody's
 * account, and it is not useful to the person who can just ask again.
 */
final readonly class InvitationAcceptanceController
{
    public function __construct(
        private FindInvitation $invitations,
        private EventDispatcher $events,
        private Clock $clock,
        private Redirector $redirects,
        private DomainErrorPresenter $errors,
    ) {}

    public function show(string $token): View
    {
        $invitation = $this->invitation($token);

        if (! $invitation->isReady()) {
            return $this->problem($invitation->email, __('trainee.invitation.problem.'.$invitation->state));
        }

        return view('trainee.invitation.choose', ['invitation' => $invitation]);
    }

    public function accept(AcceptInvitationRequest $request, string $token): View|RedirectResponse
    {
        /** @var array{password: string} $data */
        $data = $request->validated();

        $known = $this->invitation($token);

        try {
            $this->events->dispatch(new InvitationAcceptanceRequested(
                Id::generate(),
                $this->clock->now(),
                InvitationToken::fromSecret($token),
                $data['password'],
            ));
        } catch (DomainRuleViolation|MissingResource $refusal) {
            // The form has no address field: the page already knows whose link this
            // is, and an unknown token never gets this far - it answers 404.
            return $this->problem(
                $known->email,
                $this->errors->present($refusal)->message ?? __('trainee.invitation.problem.expired'),
            );
        }

        // Choosing the password signs the person in: they proved they hold the link and
        // they chose the secret in the same request, so asking for it again is a step with
        // nothing in it. The guard is the trainee's own - never the panel's - and the
        // session id changes with the login, so a token fixed before it is not the one in
        // use after it. The link is spent by the command above, so this cannot be replayed.
        Auth::guard('trainee')->loginUsingId($known->traineeId);
        $request->session()->regenerate();

        return $this->redirects->route(
            $known->courseId === null ? 'learner.courses.index' : 'learner.courses.show',
            $known->courseId === null ? [] : ['course' => $known->courseId],
        );
    }

    private function invitation(string $token): InvitationView
    {
        $invitation = $this->invitations->byToken(InvitationToken::fromSecret($token));

        if ($invitation === null) {
            abort(404);
        }

        return $invitation;
    }

    private function problem(string $email, string $message): View
    {
        return view('trainee.invitation.problem', ['email' => $email, 'message' => $message]);
    }
}

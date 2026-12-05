<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Infrastructure\Http;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
use Vakproef\Trainee\Domain\Exception\InvitationAlreadyUsed;
use Vakproef\Trainee\Domain\InvitationToken;

/**
 * The page a link opens, and the one write behind it.
 *
 * A link that no longer works gets a sentence and a way to ask for a new one, never a
 * stack trace and never a different sentence for "expired" than for "already used":
 * the difference tells a stranger who holds the mail what happened to somebody's
 * account, and it is not useful to the person who can just ask again.
 *
 * The one case that is *not* that sentence: two people redeeming one link in the same
 * moment. The link read as ready a heartbeat ago, so the caller did nothing wrong - but
 * it lost, and it hears 409 and a code (`invitation_already_used`) instead of whatever
 * the database said about two writers on one row (PW-17).
 */
final readonly class InvitationAcceptanceController
{
    /** The header that carries the named code next to a rendered page. */
    public const REFUSAL_HEADER = 'X-Refusal-Code';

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

    public function accept(AcceptInvitationRequest $request, string $token): Response|RedirectResponse|JsonResponse
    {
        /** @var array{password: string} $data */
        $data = $request->validated();

        $known = $this->invitation($token);

        // A link that is spent or expired *before* anyone writes is the sentence page, in
        // the same request that would have written: no event, no transaction, and no way
        // to tell "already used" from "expired" for a stranger who holds the mail.
        if (! $known->isReady()) {
            return $this->problemResponse($known->email, __('trainee.invitation.problem.'.$known->state));
        }

        try {
            $this->events->dispatch(new InvitationAcceptanceRequested(
                Id::generate(),
                $this->clock->now(),
                InvitationToken::fromSecret($token),
                $data['password'],
            ));
        } catch (DomainRuleViolation|MissingResource $refusal) {
            // Ready a moment ago and gone now, with "already used" in hand: somebody else
            // redeemed the link between the read and the write. That is a race the caller
            // lost, and it is named, not an error page.
            if ($refusal instanceof InvitationAlreadyUsed) {
                return $this->lost($request, $known->email, $refusal);
            }

            // Everything else (a link that expired between the two requests) keeps the
            // sentence the page has always shown.
            return $this->problemResponse(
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

    /**
     * The refusal a caller that lost the race reads: 409, one code, one sentence.
     *
     * A browser is posting a form, so it gets the same page it would get for a spent link,
     * with the code in a header and the status that says "this state, not yours". A client
     * that asked for JSON gets the code in the body, exactly like the API's refusals.
     */
    private function lost(Request $request, string $email, DomainRuleViolation $refusal): Response|JsonResponse
    {
        $presented = $this->errors->present($refusal);

        if ($presented === null) {
            return $this->problemResponse($email, __('trainee.invitation.problem.used'));
        }

        if ($request->expectsJson()) {
            return response()->json($presented->toArray(), $presented->status);
        }

        return $this->problemResponse($email, $presented->message, $presented->status, $presented->code);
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

    private function problemResponse(string $email, string $message, int $status = 200, ?string $code = null): Response
    {
        $response = response()->view('trainee.invitation.problem', ['email' => $email, 'message' => $message], $status);

        if ($code !== null) {
            $response->headers->set(self::REFUSAL_HEADER, $code);
        }

        return $response;
    }
}

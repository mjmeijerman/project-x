<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Infrastructure\Http;

use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Redirector;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Domain\Event\InvitationResendRequested;

/**
 * "Stuur mij een nieuwe link", from the expired page.
 *
 * Anyone may ask, an unknown address gets the same answer, and the reply never says
 * whether the address is known: the mail either arrives or it does not.
 */
final readonly class InvitationResendController
{
    public function __construct(
        private EventDispatcher $events,
        private Clock $clock,
        private Redirector $redirects,
    ) {}

    public function store(ResendInvitationRequest $request): RedirectResponse
    {
        /** @var array{email: string} $data */
        $data = $request->validated();

        $this->events->dispatch(new InvitationResendRequested(
            Id::generate(),
            $this->clock->now(),
            $data['email'],
        ));

        return $this->redirects->route('login')->with('status', __('trainee.invitation.resent'));
    }
}

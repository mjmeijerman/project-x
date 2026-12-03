<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Support\Accounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use Vakproef\Shared\Application\Account\PasswordResetMailer;
use Vakproef\Shared\Domain\Account\AccountToken;
use Vakproef\Shared\Domain\Account\AccountTokens;
use Vakproef\Shared\Domain\Clock;

/**
 * "Wachtwoord vergeten": one form for both doors, one reply sentence for every address.
 *
 * A known address gets a mail; an unknown one gets the same page, the same sentence and
 * the same timing, because the only thing that may differ between the two is what
 * arrives in a mailbox. Five asks per address per hour: a mail per second is a way to
 * annoy somebody, not to help them.
 */
final readonly class RequestPasswordResetController
{
    private const MAX_PER_HOUR = 5;

    public function __construct(
        private Accounts $accounts,
        private AccountTokens $tokens,
        private PasswordResetMailer $mailer,
        private Clock $clock,
    ) {}

    public function show(): View
    {
        return view('auth.password.forgot');
    }

    public function send(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:191'],
        ]);

        $email = (string) $data['email'];
        $now = $this->clock->now();

        RateLimiter::attempt(
            'password-reset:'.mb_strtolower($email),
            self::MAX_PER_HOUR,
            function () use ($email, $now): void {
                $target = $this->accounts->find($email);

                if ($target === null) {
                    return;
                }

                $token = AccountToken::mint();
                $this->tokens->issue($target->audience, $email, $token, $now);
                $this->mailer->send($target->name, $email, $token, AccountToken::expiryFrom($now));
            },
            3600,
        );

        return redirect()
            ->route('password.request.show')
            ->with('status', __('admin.reset.sent'));
    }
}

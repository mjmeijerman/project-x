<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Account;

use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\EmailCodes;
use Vakproef\Shared\Domain\Account\MailedCode;
use Vakproef\Shared\Domain\Account\PendingEnrolment;
use Vakproef\Shared\Domain\Account\PendingEnrolmentState;
use Vakproef\Shared\Domain\Account\RecoveryCodes;
use Vakproef\Shared\Domain\Account\TotpVerifier;
use Vakproef\Shared\Domain\Account\TwoFactorAccounts;
use Vakproef\Shared\Domain\Account\TwoFactorMethod;

/**
 * The enrolment a person walks through once: pick a method, prove it, keep ten codes.
 *
 * Everything here is a query or a cache write until the moment the factor is confirmed;
 * that last step is one intent event, dispatched by the controller, and a command that
 * owns the transaction. Splitting it this way is what keeps "enrolment" from being a
 * controller that writes three columns.
 *
 * Two methods, one shape: both start with "we are waiting for a code" and end with
 * "confirmed". The app's code is proved against a secret nobody has seen yet; the mailed
 * code is proved against the cache entry that issued it.
 */
final readonly class TwoFactorEnrolment
{
    public function __construct(
        private TwoFactorAccounts $factors,
        private PendingEnrolment $enrolments,
        private EmailCodes $codes,
        private TwoFactorCodeMailer $mailer,
        private TotpVerifier $totp,
        private RecoveryCodes $recoveryCodes,
    ) {}

    /**
     * Start, or restart, an enrolment for this account. The app path mints a secret and
     * remembers it; the mail path issues a code and mails it, and says whether the send
     * limit allowed that.
     */
    public function begin(
        Audience $audience,
        string $accountId,
        TwoFactorMethod $method,
        \DateTimeImmutable $at,
    ): TwoFactorEnrolmentStart {
        if ($method === TwoFactorMethod::Email) {
            $state = $this->enrolments->remember($audience, $accountId, $method, null, $at);
            $code = MailedCode::mint();
            $sent = $this->codes->issue($audience, $accountId, $code, $at);

            if ($sent) {
                $address = $this->factors->addressOf($audience, $accountId);

                if ($address !== null) {
                    $this->mailer->send($address, $code, EmailCodes::TTL_MINUTES);
                }
            }

            return TwoFactorEnrolmentStart::forEmail($sent, $state);
        }

        $secret = $this->totp->generateSecret();
        $state = $this->enrolments->remember($audience, $accountId, $method, $secret, $at);
        $address = $this->factors->addressOf($audience, $accountId) ?? '';

        return TwoFactorEnrolmentStart::forApp(
            $secret,
            $this->totp->provisioningUri($secret, $address, (string) config('app.name')),
            $state,
        );
    }

    public function pending(Audience $audience, string $accountId): ?PendingEnrolmentState
    {
        return $this->enrolments->find($audience, $accountId);
    }

    /**
     * The codes a confirmed enrolment shows once, hashed for the row: the plaintext goes
     * into the response and nowhere else.
     *
     * @return array{plain: list<string>, hashes: list<string>}
     */
    public function mintRecoveryCodes(): array
    {
        $plain = $this->recoveryCodes->mint();
        $hashes = [];

        foreach ($plain as $code) {
            $hashes[] = RecoveryCodes::hash($code);
        }

        return ['plain' => $plain, 'hashes' => $hashes];
    }

    public function forget(Audience $audience, string $accountId): void
    {
        $this->enrolments->forget($audience, $accountId);
    }
}

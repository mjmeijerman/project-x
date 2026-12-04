<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Account;

use Psr\Log\LoggerInterface;
use Vakproef\Shared\Domain\Account\EmailCodes;
use Vakproef\Shared\Domain\Account\MailedCode;
use Vakproef\Shared\Domain\Account\PendingTwoFactor;
use Vakproef\Shared\Domain\Account\PendingTwoFactorState;
use Vakproef\Shared\Domain\Account\RecoveryCodes;
use Vakproef\Shared\Domain\Account\TotpStepGuard;
use Vakproef\Shared\Domain\Account\TotpVerifier;
use Vakproef\Shared\Domain\Account\TwoFactorAccounts;
use Vakproef\Shared\Domain\Account\TwoFactorState;

/**
 * Step two of a sign-in: a query, one pending-state write, and no event.
 *
 * Nothing in a bounded context changes when somebody types six digits, so nothing is
 * dispatched: the account row is read, the code is checked against it (or against the
 * mailed code in the cache), the spent step is claimed, and the pending state is marked
 * passed. A command here would be an event for a fact that is "the person in front of
 * this browser knows the code", which is not a fact about the domain.
 *
 * Every refusal is logged with the reason and answered with the same sentence by the
 * caller: the reason is for the operator, the sentence is for everybody.
 */
final readonly class TwoFactorChallenge
{
    public function __construct(
        private TwoFactorAccounts $factors,
        private PendingTwoFactor $pending,
        private TotpVerifier $totp,
        private TotpStepGuard $steps,
        private EmailCodes $codes,
        private TwoFactorCodeMailer $mailer,
        private LoggerInterface $log,
    ) {}

    public function state(PendingTwoFactorState $pending): ?TwoFactorState
    {
        return $this->factors->state($pending->audience, $pending->accountId);
    }

    /**
     * Put a code in the mailbox of an account that signs in by mail.
     *
     * Called when the challenge page is drawn, because a mailed code has no app to read
     * it from: without this the e-mail method would be a page asking for a code nobody
     * sent. Not on every draw, though - a wrong guess renders the page again, and a mail
     * per guess would spend the three-per-quarter-hour limit on the person herself. A
     * code that is still standing with attempts left is left alone.
     *
     * Like verification, this is a cache write and a mail, and no event: nothing in a
     * bounded context changed.
     */
    public function sendCode(PendingTwoFactorState $pending, \DateTimeImmutable $at): CodeMailResult
    {
        $state = $this->state($pending);

        if ($state === null || ! $state->usesEmail()) {
            return CodeMailResult::NotByMail;
        }

        if ($this->codes->outstanding($pending->audience, $pending->accountId, $at)) {
            return CodeMailResult::Standing;
        }

        $code = MailedCode::mint();

        if (! $this->codes->issue($pending->audience, $pending->accountId, $code, $at)) {
            $this->log->warning('two factor code not mailed', [
                'audience' => $pending->audience->value,
                'account_id' => $pending->accountId,
                'reason' => 'send_limit',
            ]);

            return CodeMailResult::Limited;
        }

        $address = $this->factors->addressOf($pending->audience, $pending->accountId);

        if ($address === null) {
            return CodeMailResult::Failed;
        }

        $this->mailer->send($address, $code, EmailCodes::TTL_MINUTES);

        $this->log->info('two factor code mailed', [
            'audience' => $pending->audience->value,
            'account_id' => $pending->accountId,
        ]);

        return CodeMailResult::Sent;
    }

    /**
     * The code for the method the account chose: TOTP with a claimed step, or the six
     * digits the cache is holding.
     */
    public function verify(PendingTwoFactorState $pending, string $code, \DateTimeImmutable $at): TwoFactorOutcome
    {
        $state = $this->state($pending);

        if ($state === null) {
            return $this->refuse($pending, 'not_enrolled');
        }

        if ($pending->failedAttempts() >= PendingTwoFactor::MAX_ATTEMPTS) {
            return $this->refuse($pending, 'too_many_attempts');
        }

        if ($state->usesEmail()) {
            $result = $this->codes->verify($pending->audience, $pending->accountId, $code, $at);

            return $result->accepted()
                ? $this->pass($pending, $at)
                : $this->refuse($pending, $result->reason());
        }

        if (! $state->hasTOTPSecret()) {
            return $this->refuse($pending, 'not_enrolled');
        }

        $step = $this->totp->matchedStep((string) $state->secret, $code, $at);

        if ($step === null) {
            return $this->refuse($pending, 'wrong_code');
        }

        if (! $this->steps->claim($pending->audience, $pending->accountId, $step, $at)) {
            return $this->refuse($pending, 'reused_step');
        }

        return $this->pass($pending, $at);
    }

    /**
     * A recovery code: it signs in and it costs the factor, so the caller has to end
     * the enrolment once this answers passedWithRecoveryCode().
     */
    public function recover(PendingTwoFactorState $pending, string $code, \DateTimeImmutable $at): TwoFactorOutcome
    {
        $state = $this->state($pending);

        if ($state === null) {
            return $this->refuse($pending, 'not_enrolled');
        }

        if ($pending->failedAttempts() >= PendingTwoFactor::MAX_ATTEMPTS) {
            return $this->refuse($pending, 'too_many_attempts');
        }

        $hash = RecoveryCodes::hash($code);

        if ($state->accepts($hash)) {
            $this->factors->spendRecoveryCode($pending->audience, $pending->accountId, $hash);
            $this->pending->save($pending->passed($at));
            $this->log->info('two factor accepted with a recovery code', [
                'audience' => $pending->audience->value,
                'account_id' => $pending->accountId,
            ]);

            return TwoFactorOutcome::passedWithRecoveryCode();
        }

        if ($state->hasSpent($hash)) {
            return $this->refuse($pending, 'recovery_code_already_used');
        }

        return $this->refuse($pending, 'wrong_recovery_code');
    }

    /**
     * A code typed to confirm a new app, before the factor exists on the row: the
     * secret is the pending enrolment's, and matching it is the only question.
     */
    public function confirmsTotp(string $secret, string $code, \DateTimeImmutable $at): bool
    {
        return $this->totp->matchedStep($secret, $code, $at) !== null;
    }

    private function pass(PendingTwoFactorState $pending, \DateTimeImmutable $at): TwoFactorOutcome
    {
        $this->pending->save($pending->passed($at));

        $this->log->info('two factor accepted', [
            'audience' => $pending->audience->value,
            'account_id' => $pending->accountId,
        ]);

        return TwoFactorOutcome::passed();
    }

    private function refuse(PendingTwoFactorState $pending, string $reason): TwoFactorOutcome
    {
        $this->pending->save($pending->withAttempt(new \DateTimeImmutable('now', new \DateTimeZone('UTC'))));

        // One line per refusal, and the reason is the only thing that differs between
        // them: wrong, expired, replayed, unenrolled, too many.
        $this->log->warning('two factor refused', [
            'audience' => $pending->audience->value,
            'account_id' => $pending->accountId,
            'reason' => $reason,
            'attempts' => $pending->failedAttempts() + 1,
        ]);

        return TwoFactorOutcome::refused($reason);
    }
}

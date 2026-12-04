<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Account;

/**
 * Six digits by mail, with the two limits that make a mailed code not a way to flood
 * somebody's inbox and somebody's bill.
 *
 * - A code is valid for ten minutes and five attempts. A sixth attempt is refused even
 *   when the sixth guess would have been right: an attacker with the form open must
 *   start over, which costs a mail, which is rate-limited.
 * - Three mails per account per fifteen minutes. A request a second apart is a person
 *   typing, a request a hundred times a second is an abuse, and only the second one
 *   needs an answer other than the sentence.
 *
 * The code is stored hashed: a cache dump is not a list of working codes.
 */
interface EmailCodes
{
    public const TTL_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public const MAX_SENDS = 3;

    public const SEND_WINDOW_MINUTES = 15;

    public const DIGITS = 6;

    /**
     * Mints and stores a code, then answers whether the send limit allows mailing it.
     * false means: nothing was stored, mail nothing.
     */
    public function issue(Audience $audience, string $accountId, string $code, \DateTimeImmutable $at): bool;

    public function verify(Audience $audience, string $accountId, string $code, \DateTimeImmutable $at): EmailCodeResult;

    /**
     * Whether a code is standing that has time and attempts left.
     *
     * Asked before mailing another one: the challenge page is rendered again after a
     * wrong guess, and a page that mails a code every time it is drawn turns five
     * attempts into five mails.
     */
    public function outstanding(Audience $audience, string $accountId, \DateTimeImmutable $at): bool;

    public function forget(Audience $audience, string $accountId): void;
}

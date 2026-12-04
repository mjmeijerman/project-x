<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Account;

/**
 * The six digits a mail carries, minted where the rule about them lives.
 *
 * `random_int` and not `rand()` over a range: the value is a secret, and an even
 * distribution over a million values is cheaper than explaining a bias later. Padding
 * keeps a code like 000042 six digits long, because a person reading it from a mail
 * counts six.
 */
final class MailedCode
{
    public static function mint(): string
    {
        return str_pad((string) random_int(0, 999999), EmailCodes::DIGITS, '0', STR_PAD_LEFT);
    }
}

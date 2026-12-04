<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Account;

use Vakproef\Shared\Domain\Account\RecoveryCodes;
use Vakproef\Shared\Domain\Account\TotpVerifier;

/**
 * The second factor of the demo accounts: one fixed TOTP key, ten fixed recovery codes.
 *
 * Fixed, because the Playwright journeys and the demo walkthrough have to know what to
 * type, and a key that changes per seed makes "the login journey" a different test every
 * run. It is a value with a public one, so it exists in local and testing only - the
 * seeders that use it already refuse to run anywhere else.
 *
 * The printing rule the spec is strict about: the key and an otpauth:// URI, never a
 * code. A code in a log line is a code somebody else can use, and the point of printing
 * the key is to let a person (or a browser test) compute their own.
 */
final class DemoTwoFactor
{
    private const SEED_PREFIX = 'vakproef-demo:';

    /**
     * One key per seeded account, derived from the address so both sides can compute it.
     *
     * Derived rather than one shared value: two demo accounts with the same key would
     * mean a code from one signs in the other, and that is exactly the mistake a demo
     * seed should not teach. The rule is written down in tests/e2e/support/totp.ts too.
     */
    public static function keyFor(string $email): string
    {
        return TotpVerifier::secretFromSeed(self::SEED_PREFIX.strtolower($email));
    }

    /**
     * Ten codes from the same alphabet the real mint uses, generated once and written
     * down here: index-based so a test can name the third one without re-deriving it.
     *
     * @return list<string>
     */
    public static function recoveryCodes(): array
    {
        $codes = [];
        $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

        for ($index = 0; $index < RecoveryCodes::COUNT; $index++) {
            $codes[] = substr($alphabet, $index, 5).'-'.substr($alphabet, $index + 5, 5);
        }

        return $codes;
    }

    /**
     * @return list<string>
     */
    public static function recoveryCodeHashes(): array
    {
        $hashes = [];

        foreach (self::recoveryCodes() as $code) {
            $hashes[] = RecoveryCodes::hash($code);
        }

        return $hashes;
    }

    public static function uri(string $email): string
    {
        return (new TotpVerifier)->provisioningUri(self::keyFor($email), $email, (string) config('app.name'));
    }
}

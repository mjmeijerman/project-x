<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Account;

/**
 * Ten codes that sign you in once and cost you the factor, so a stolen one cannot
 * stay useful.
 *
 * Shaped for a person: ten characters in two groups of five, from an alphabet without
 * 0/O or 1/I, because a recovery code is read off a screen, written on paper, and typed
 * a year later. Stored hashed and salted by nothing (they are 50 bits of randomness, so
 * an unsalted sha256 is not a brute-force target), the same rule the account tokens
 * follow.
 *
 * Ten is not a design choice here, it is what the specification says; the constant is,
 * so the tests and the seeder cannot disagree with the migration about it.
 */
final readonly class RecoveryCodes
{
    public const COUNT = 10;

    private const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    private const LENGTH = 10;

    /**
     * @return list<string> the plaintext codes: they exist here, in the response that
     *                      shows them once, and nowhere else
     */
    public function mint(): array
    {
        $codes = [];

        for ($index = 0; $index < self::COUNT; $index++) {
            $codes[] = $this->one();
        }

        return $codes;
    }

    /**
     * What a person types and what the database holds: case and the grouping dash are
     * presentation, so both are removed before the hash.
     */
    public static function normalise(string $code): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    public static function hash(string $code): string
    {
        return hash('sha256', self::normalise($code));
    }

    private function one(): string
    {
        $characters = '';

        for ($index = 0; $index < self::LENGTH; $index++) {
            $characters .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return substr($characters, 0, 5).'-'.substr($characters, 5);
    }
}

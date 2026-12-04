<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Account;

/**
 * RFC 6238, and nothing around it: HMAC-SHA1, a 30-second step, six digits, one step
 * of drift either way.
 *
 * First-party on purpose. The whole algorithm is thirty lines of SPL, and the
 * alternative is a package that brings its own ideas about drift, digits and replay
 * along with it. The vectors from RFC 6238 Appendix B are a test, so "we wrote it
 * ourselves" is a claim the suite checks rather than a hope.
 *
 * The secret is base32 (RFC 4648) because that is what every authenticator app scans
 * and what an otpauth:// URI carries; the codes never touch the database.
 */
final readonly class TotpVerifier
{
    public const STEP_SECONDS = 30;

    public const DIGITS = 6;

    /** One step either side of now: a phone whose clock is 30 seconds off still works. */
    public const DRIFT_STEPS = 1;

    /** 160 bits, which is what RFC 4226 section 4 recommends for the shared secret. */
    public const SECRET_BYTES = 20;

    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /**
     * A secret for a new authenticator: 160 random bits, base32, no padding.
     */
    public function generateSecret(): string
    {
        return self::encodeBase32(random_bytes(self::SECRET_BYTES));
    }

    public function codeAt(string $secret, \DateTimeImmutable $at, int $digits = self::DIGITS): string
    {
        return $this->codeForStep($secret, intdiv($at->getTimestamp(), self::STEP_SECONDS), $digits);
    }

    /**
     * The step counter this code belongs to, or null when it matches nothing in the
     * window. The caller records the step, which is what makes a code single-use even
     * though it stays valid for a minute.
     */
    public function matchedStep(string $secret, string $code, \DateTimeImmutable $at, int $digits = self::DIGITS): ?int
    {
        $digitsInCode = preg_replace('/\D/', '', $code);

        if ($digitsInCode === null || strlen($digitsInCode) !== $digits) {
            return null;
        }

        $step = intdiv($at->getTimestamp(), self::STEP_SECONDS);

        for ($offset = -self::DRIFT_STEPS; $offset <= self::DRIFT_STEPS; $offset++) {
            $candidate = $step + $offset;

            if (hash_equals($this->codeForStep($secret, $candidate, $digits), $digitsInCode)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * What the QR code encodes, and what a person types when the camera will not focus.
     */
    public function provisioningUri(string $secret, string $account, string $issuer): string
    {
        return sprintf(
            'otpauth://totp/%s:%s?secret=%s&issuer=%s&algorithm=SHA1&digits=%d&period=%d',
            rawurlencode($issuer),
            rawurlencode($account),
            $secret,
            rawurlencode($issuer),
            self::DIGITS,
            self::STEP_SECONDS,
        );
    }

    /**
     * The secret is grouped in fours for a person reading it off a screen; the groups
     * are not part of it and an authenticator accepts either spelling.
     */
    public static function groupSecret(string $secret): string
    {
        return trim((string) chunk_split($secret, 4, ' '));
    }

    /**
     * A secret derived from a seed instead of the machine's randomness.
     *
     * Only the demo seeders use it, and only because a browser test has to know the key
     * before the stack exists. Never call it for an account a person enrolled: their key
     * comes from generateSecret(), which nothing can reproduce.
     */
    public static function secretFromSeed(string $seed): string
    {
        return self::encodeBase32(substr(hash('sha256', $seed, true), 0, self::SECRET_BYTES));
    }

    private function codeForStep(string $secret, int $step, int $digits): string
    {
        $key = self::decodeBase32($secret);
        $counter = pack('N2', intdiv($step, 4294967296) & 0xFFFFFFFF, $step & 0xFFFFFFFF);
        $hash = hash_hmac('sha1', $counter, $key, true);

        $offset = ord($hash[19]) & 0x0F;
        $value = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        return str_pad((string) ($value % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    private static function encodeBase32(string $bytes): string
    {
        $bits = '';

        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        $encoded = '';

        foreach (str_split($bits, 5) as $group) {
            $index = (int) bindec(str_pad($group, 5, '0', STR_PAD_RIGHT));
            $encoded .= substr(self::ALPHABET, $index, 1);
        }

        return $encoded;
    }

    /**
     * A secret back to bytes. Whitespace is dropped, because the page shows the secret in
     * fours and somebody will read it back the way it was shown; anything else outside the
     * base32 alphabet is refused instead of quietly removed, because a stripped character
     * turns into a different key and a "the code does not work" nobody can explain.
     */
    private static function decodeBase32(string $secret): string
    {
        $clean = strtoupper((string) preg_replace('/\s+/', '', $secret));
        $bits = '';

        foreach (str_split($clean) as $character) {
            $position = strpos(self::ALPHABET, $character);

            if ($position === false) {
                throw new \InvalidArgumentException('That is not a base32 secret.');
            }

            $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
        }

        $bytes = '';

        foreach (str_split($bits, 8) as $group) {
            if (strlen($group) === 8) {
                $bytes .= chr(((int) bindec($group)) & 0xFF);
            }
        }

        return $bytes;
    }
}

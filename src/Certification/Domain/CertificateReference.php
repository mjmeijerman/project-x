<?php

declare(strict_types=1);

namespace Vakproef\Certification\Domain;

use Vakproef\Certification\Domain\Exception\InvalidCertificateReference;

/**
 * The reference a third party reads off the certificate and types into a browser.
 *
 * CERT-2026-7F6K-9QX2: what it is, the year it was issued in, and eight characters
 * drawn from the CSPRNG, grouped four and four so it can be read over the telephone
 * and typed back without errors.
 *
 * Random on purpose. The gapless sequence this replaces let anyone walk
 * /certificates/CERT-2026-000001, ...000002, ...000003 and read every learner's name
 * and course without a login, and the digits themselves announced how many
 * certificates this instance had issued. The witness that sequence provided - "the Nth
 * number proves N issues" - is the table: a certificate row is append-only, so the row
 * set is the count. One identifier, no ordinal.
 *
 * The alphabet is deliberately small: no vowels, so a random grouping cannot spell a
 * word in Dutch or English, and no L, which sits next to 1 in hand writing and in most
 * fonts. Thirty symbols, ~4.9 bits each, eight characters: ~39 bits, so the space is not
 * something a person with a browser can walk, whatever the rate limiter allows.
 *
 * The year is not an ordinal either: two certificates issued the same day share the
 * year and nothing else. It stays because it is the one part a human uses, and the
 * issue date is printed next to it anyway.
 */
final readonly class CertificateReference implements \Stringable
{
    /**
     * 0-9 and B C D F G H J K M N P Q R S T V W X Y Z: no A E I O U, no L.
     *
     * The domain owns the alphabet even though the bytes come from outside it: a later
     * "let us just use full base32" would reintroduce the vowels, and every test that
     * asserts on a generated set reads this.
     */
    public const ALPHABET = '0123456789BCDFGHJKMNPQRSTVWXYZ';

    public const LENGTH = 8;

    /**
     * The highest multiple of thirty that fits a byte (8 * 30 = 240). A byte at or above
     * it is thrown away rather than folded, so every symbol is equally likely: the modulo
     * of the full 0-255 range would make the first sixteen symbols 1.6x as likely, which
     * is a bias a counter-shaped reference does not have but a sloppy one does.
     */
    private const UNBIASED_BELOW = 240;

    /**
     * A hard stop on the sampler, so a byte source that only ever returns a rejected
     * value refuses instead of hanging. Sixteen bytes of every 256 are rejected, so a
     * real source reaching a hundred rejections in a row is 16^-100: it never happens.
     */
    private const MAX_DRAWS = 100;

    private const GENERATED = '/^CERT-(?<year>[0-9]{4})-(?<groups>[0-9BCDFGHJKMNPQRSTVWXYZ]{4}-[0-9BCDFGHJKMNPQRSTVWXYZ]{4})$/';

    /**
     * The form issued before this reference existed: CERT-2026-000123.
     *
     * Accepted on the way in and never produced again. A document someone already holds
     * must keep resolving to a page that says what it says; rewriting an issued number
     * would break the copy in an employer's file, so those rows keep their value and age
     * out of relevance on their own.
     */
    private const LEGACY = '/^CERT-(?<year>[0-9]{4})-(?<sequence>[0-9]{6})$/';

    private function __construct(private string $value, private int $year) {}

    public function __toString(): string
    {
        return $this->value;
    }

    /**
     * Reads a reference off the wire, case-insensitively: a lowercase paste resolves.
     *
     * No check character: the only thing that validates a reference is a lookup, and a
     * mistyped one already answers "does not exist" on that same lookup.
     */
    public static function fromString(string $value): self
    {
        $value = strtoupper(trim($value));

        foreach ([self::GENERATED, self::LEGACY] as $pattern) {
            if (preg_match($pattern, $value, $matches) === 1) {
                return new self($value, (int) $matches['year']);
            }
        }

        throw InvalidCertificateReference::becauseOfFormat($value);
    }

    /**
     * The reference for a certificate issued in $year, drawn from $bytes.
     *
     * Bytes, not a number and not a hash of one: a hash of a sequence is the same hole
     * in a different font, and a counter is the hole itself.
     */
    public static function generate(int $year, CertificateReferenceBytes $bytes): self
    {
        if ($year < 2000 || $year > 9999) {
            throw InvalidCertificateReference::becauseOfYear($year);
        }

        $characters = '';
        $drawn = 0;

        while (strlen($characters) < self::LENGTH) {
            $byte = $bytes->byte();

            if ($byte < 0 || $byte > 255) {
                throw InvalidCertificateReference::becauseOfByte($byte);
            }

            if (++$drawn > self::MAX_DRAWS) {
                throw InvalidCertificateReference::becauseOfEntropy(self::MAX_DRAWS);
            }

            if ($byte >= self::UNBIASED_BELOW) {
                continue;
            }

            $characters .= self::ALPHABET[$byte % strlen(self::ALPHABET)];
        }

        return new self(
            sprintf('CERT-%04d-%s-%s', $year, substr($characters, 0, 4), substr($characters, 4, 4)),
            $year,
        );
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function year(): int
    {
        return $this->year;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}

<?php

declare(strict_types=1);

namespace Credentia\Certification\Domain;

use Credentia\Certification\Domain\Exception\InvalidCertificateNumber;

/**
 * The number a third party reads off the certificate and types into a browser.
 *
 * CERT-2026-000123: a prefix that says what it is, the year it was issued in, and a
 * sequence that restarts every year. Not a uuid, on purpose - a person has to be able
 * to read it over the telephone, and a 36-character hex string cannot be.
 *
 * No check character: the only thing that validates a number is a lookup, and a
 * mistyped number already answers "does not exist" on that same lookup. A checksum
 * would add a second way to be wrong without adding a way to be right.
 */
final readonly class CertificateNumber implements \Stringable
{
    private const PATTERN = '/^CERT-(?<year>[0-9]{4})-(?<sequence>[0-9]{6})$/';

    private function __construct(private string $value) {}

    public function __toString(): string
    {
        return $this->value;
    }

    public static function fromString(string $value): self
    {
        if (preg_match(self::PATTERN, $value) !== 1) {
            throw InvalidCertificateNumber::becauseOfFormat($value);
        }

        return new self($value);
    }

    /**
     * The number for the nth certificate of a year, allocated by the sequence port.
     */
    public static function forSequence(int $year, int $sequence): self
    {
        if ($year < 2000 || $year > 9999) {
            throw InvalidCertificateNumber::becauseOfYear($year);
        }

        if ($sequence < 1 || $sequence > 999999) {
            throw InvalidCertificateNumber::becauseOfSequence($sequence);
        }

        return new self(sprintf('CERT-%04d-%06d', $year, $sequence));
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}

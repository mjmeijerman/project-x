<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Domain;

use Credentia\Enrollment\Domain\Exception\InvalidLearnerName;

/**
 * The name a certificate will show, as Enrollment was given it.
 *
 * Enrollment is not the identity context: it stores nothing about a person except
 * the name the certificate has to carry, and it stores it as a snapshot. A rename in
 * the identity system therefore cannot silently rewrite a certificate already issued.
 */
final readonly class LearnerName implements \Stringable
{
    private const MAX_LENGTH = 120;

    private function __construct(private string $value) {}

    public function __toString(): string
    {
        return $this->value;
    }

    public static function fromString(string $value): self
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $value));

        if ($name === '') {
            throw InvalidLearnerName::becauseEmpty();
        }

        if (mb_strlen($name) > self::MAX_LENGTH) {
            throw InvalidLearnerName::becauseTooLong(self::MAX_LENGTH);
        }

        if (preg_match('/[\x00-\x1f\x7f]/u', $name) === 1) {
            throw InvalidLearnerName::becauseOfControlCharacters();
        }

        return new self($name);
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

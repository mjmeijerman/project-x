<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Account;

/**
 * The single-use secret in an account link, and the hash that is stored.
 *
 * The same shape the trainee invitation has used since the first release: 256 bits
 * from random_bytes, so an unsalted sha256 is not a brute-force target; the plaintext
 * exists in the mail and in the request that follows the link, and nowhere at rest.
 */
final readonly class AccountToken implements \Stringable
{
    public const LIFETIME_HOURS = 48;

    private const SECRET_BYTES = 32;

    private function __construct(private string $secret, private string $hash) {}

    public function __toString(): string
    {
        return $this->secret;
    }

    public static function mint(): self
    {
        $secret = bin2hex(random_bytes(self::SECRET_BYTES));

        return new self($secret, self::hashOf($secret));
    }

    public static function fromSecret(string $secret): self
    {
        return new self($secret, self::hashOf($secret));
    }

    public static function hashOf(string $secret): string
    {
        return hash('sha256', $secret);
    }

    public static function expiryFrom(\DateTimeImmutable $at): \DateTimeImmutable
    {
        return $at->add(new \DateInterval(sprintf('PT%dH', self::LIFETIME_HOURS)));
    }

    public function secret(): string
    {
        return $this->secret;
    }

    public function hash(): string
    {
        return $this->hash;
    }
}

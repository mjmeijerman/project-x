<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Domain;

/**
 * The single-use secret in the invitation link, and the hash that is stored.
 *
 * The plaintext exists in two places and nowhere else: the mail that carries it and
 * the request that follows the link. Everything at rest is the hash, which is why a
 * dump of the trainee schema cannot be replayed into an account.
 *
 * The secret is 256 bits from random_bytes, so a hash without a salt is not a
 * brute-force target: there is nothing to guess.
 */
final readonly class InvitationToken implements \Stringable
{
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

    /**
     * The token as it arrives from a link: only the secret, and the hash computed
     * from it. A caller never gets to state a hash.
     */
    public static function fromSecret(string $secret): self
    {
        return new self($secret, self::hashOf($secret));
    }

    public static function hashOf(string $secret): string
    {
        return hash('sha256', $secret);
    }

    /**
     * The value that appears in the link. Empty for a token that was never minted
     * here, which keeps a route from echoing back a secret it did not issue.
     */
    public function secret(): string
    {
        return $this->secret;
    }

    public function hash(): string
    {
        return $this->hash;
    }
}

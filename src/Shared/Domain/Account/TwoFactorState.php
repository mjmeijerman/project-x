<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Account;

/**
 * What an account's second factor is, as the sign-in path needs to see it.
 *
 * Null is a real answer and the important one: an account without a state has not
 * enrolled, which is not an error and never a 500 - it is the enrolment step.
 *
 * The recovery codes are hashes with a used-marker, not a count: "this code is already
 * used" is a sentence (and a distinct log line), and a list that forgets a code the
 * moment it is spent cannot tell it apart from a typo.
 */
final readonly class TwoFactorState
{
    /**
     * @param  list<array{hash: string, used: bool}>  $recoveryCodes
     */
    public function __construct(
        public TwoFactorMethod $method,
        public ?string $secret,
        public \DateTimeImmutable $confirmedAt,
        public array $recoveryCodes,
    ) {}

    /**
     * @param  list<array{hash: string, used: bool}>  $recoveryCodes
     */
    public static function enrolled(TwoFactorMethod $method, ?string $secret, \DateTimeImmutable $confirmedAt, array $recoveryCodes): self
    {
        return new self($method, $secret, $confirmedAt, $recoveryCodes);
    }

    public function usesEmail(): bool
    {
        return $this->method->sendsAMail();
    }

    public function hasTOTPSecret(): bool
    {
        return $this->method === TwoFactorMethod::App && $this->secret !== null && $this->secret !== '';
    }

    /**
     * Whether this hash names a code that exists and was never spent.
     */
    public function accepts(string $codeHash): bool
    {
        foreach ($this->recoveryCodes as $code) {
            if (hash_equals($code['hash'], $codeHash) && ! $code['used']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether this hash names a code that exists and was spent already: the answer that
     * earns its own sentence and its own log line.
     */
    public function hasSpent(string $codeHash): bool
    {
        foreach ($this->recoveryCodes as $code) {
            if (hash_equals($code['hash'], $codeHash) && $code['used']) {
                return true;
            }
        }

        return false;
    }

    public function withSpentCode(string $codeHash): self
    {
        $codes = [];

        foreach ($this->recoveryCodes as $code) {
            $codes[] = hash_equals($code['hash'], $codeHash) ? ['hash' => $code['hash'], 'used' => true] : $code;
        }

        return new self($this->method, $this->secret, $this->confirmedAt, $codes);
    }

    /**
     * @return list<array{hash: string, used: bool}>
     */
    public function unusedRecoveryCodes(): array
    {
        return array_values(array_filter($this->recoveryCodes, static fn (array $code): bool => ! $code['used']));
    }
}

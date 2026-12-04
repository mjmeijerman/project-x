<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Account;

use Illuminate\Contracts\Cache\Repository;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\PendingTwoFactor;
use Vakproef\Shared\Domain\Account\PendingTwoFactorState;

/**
 * A half-finished sign-in, in the cache, keyed by account id.
 *
 * The cache and not the session, because the session is what the attacker who stole a
 * cookie already has: an id in it opens nothing without the factor, and the attempt
 * counter and the expiry live somewhere the browser cannot edit. The TTL is the
 * inactivity window - every save slides it, so a person who signs in after a phone call
 * is not thrown out mid-typing and a sign-in left alone for half an hour is gone.
 *
 * The store here is whatever config/cache.php says: redis in a real stack, array in the
 * suite. Neither knows what a two-factor state is.
 */
final readonly class CachePendingTwoFactor implements PendingTwoFactor
{
    public function __construct(private Repository $cache) {}

    public function start(Audience $audience, string $accountId, \DateTimeImmutable $at): PendingTwoFactorState
    {
        $state = PendingTwoFactorState::started($audience, $accountId, $at);
        $this->save($state);

        return $state;
    }

    public function find(Audience $audience, string $accountId): ?PendingTwoFactorState
    {
        $raw = $this->cache->get(self::key($audience, $accountId));

        if (! is_array($raw) || ! isset($raw['expires_at'])) {
            return null;
        }

        return new PendingTwoFactorState(
            $audience,
            $accountId,
            (int) ($raw['attempts'] ?? 0),
            new \DateTimeImmutable((string) $raw['expires_at'], new \DateTimeZone('UTC')),
            (bool) ($raw['passed'] ?? false),
        );
    }

    public function save(PendingTwoFactorState $state): void
    {
        $this->cache->put(
            self::key($state->audience, $state->accountId),
            [
                'attempts' => $state->attempts,
                'passed' => $state->passed,
                'expires_at' => $state->expiresAt->format(\DATE_ATOM),
            ],
            self::LIFETIME_MINUTES * 60,
        );
    }

    public function end(Audience $audience, string $accountId): void
    {
        $this->cache->forget(self::key($audience, $accountId));
    }

    private static function key(Audience $audience, string $accountId): string
    {
        return sprintf('two_factor:pending:%s:%s', $audience->value, $accountId);
    }
}

<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Account;

use Illuminate\Contracts\Cache\Repository;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\PendingEnrolment;
use Vakproef\Shared\Domain\Account\PendingEnrolmentState;
use Vakproef\Shared\Domain\Account\TwoFactorMethod;

/**
 * The secret between "here is your QR code" and "type the six digits it shows".
 *
 * A cache entry with a TTL, keyed by account, and deleted the moment the code confirms
 * or the person walks away. The session never carries it: a session is a cookie, and a
 * TOTP secret in a cookie is a secret written into a browser profile.
 */
final readonly class CachePendingEnrolment implements PendingEnrolment
{
    public function __construct(private Repository $cache) {}

    public function remember(Audience $audience, string $accountId, TwoFactorMethod $method, ?string $secret, \DateTimeImmutable $at): PendingEnrolmentState
    {
        $state = new PendingEnrolmentState($method, $secret, $at->add(new \DateInterval('PT'.self::LIFETIME_MINUTES.'M')));

        $this->cache->put(self::key($audience, $accountId), [
            'method' => $method->value,
            'secret' => $secret,
        ], self::LIFETIME_MINUTES * 60);

        return $state;
    }

    public function find(Audience $audience, string $accountId): ?PendingEnrolmentState
    {
        $raw = $this->cache->get(self::key($audience, $accountId));

        if (! is_array($raw) || ! isset($raw['method'])) {
            return null;
        }

        $method = TwoFactorMethod::fromStored(is_string($raw['method']) ? $raw['method'] : null);

        if ($method === null) {
            return null;
        }

        return new PendingEnrolmentState(
            $method,
            is_string($raw['secret'] ?? null) ? $raw['secret'] : null,
            new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
        );
    }

    public function forget(Audience $audience, string $accountId): void
    {
        $this->cache->forget(self::key($audience, $accountId));
    }

    private static function key(Audience $audience, string $accountId): string
    {
        return sprintf('two_factor:enrolment:%s:%s', $audience->value, $accountId);
    }
}

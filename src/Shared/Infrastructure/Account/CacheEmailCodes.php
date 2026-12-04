<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Account;

use Illuminate\Contracts\Cache\Repository;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\EmailCodeResult;
use Vakproef\Shared\Domain\Account\EmailCodes;

/**
 * Six digits in a cache entry, with the two limits the domain declares.
 *
 * What is stored is a hash of the code plus the attempt count - never the digits
 * themselves, so a cache dump is a list of useless strings. The send log is a short
 * list of timestamps rather than a counter: a counter with a TTL would let an attacker
 * spend the limit, wait for the TTL and start again while the mails it sent are still
 * in the inbox; a list of when each mail went out answers "three in the last fifteen
 * minutes" for any moment, which is the rule as written.
 */
final readonly class CacheEmailCodes implements EmailCodes
{
    public function __construct(private Repository $cache) {}

    public function issue(Audience $audience, string $accountId, string $code, \DateTimeImmutable $at): bool
    {
        if (count($this->recentSends($audience, $accountId, $at)) >= self::MAX_SENDS) {
            return false;
        }

        $this->cache->put(self::key($audience, $accountId), [
            'hash' => hash('sha256', $code),
            'attempts' => 0,
            'issued_at' => $at->getTimestamp(),
        ], self::TTL_MINUTES * 60);

        $sends = $this->recentSends($audience, $accountId, $at);
        $sends[] = $at->getTimestamp();

        $this->cache->put(self::sendsKey($audience, $accountId), $sends, self::SEND_WINDOW_MINUTES * 60);

        return true;
    }

    public function verify(Audience $audience, string $accountId, string $code, \DateTimeImmutable $at): EmailCodeResult
    {
        $raw = $this->cache->get(self::key($audience, $accountId));

        if (! is_array($raw) || ! isset($raw['hash'], $raw['issued_at'])) {
            return EmailCodeResult::Missing;
        }

        $attempts = (int) ($raw['attempts'] ?? 0);

        if ($attempts >= self::MAX_ATTEMPTS) {
            return EmailCodeResult::Exhausted;
        }

        if ($at->getTimestamp() - (int) $raw['issued_at'] > self::TTL_MINUTES * 60) {
            $this->cache->forget(self::key($audience, $accountId));

            return EmailCodeResult::Expired;
        }

        $digits = preg_replace('/\D/', '', $code);

        if ($digits === null || ! hash_equals((string) $raw['hash'], hash('sha256', $digits))) {
            $this->cache->put(self::key($audience, $accountId), [
                'hash' => (string) $raw['hash'],
                'attempts' => $attempts + 1,
                'issued_at' => (int) $raw['issued_at'],
            ], self::TTL_MINUTES * 60);

            return EmailCodeResult::Wrong;
        }

        $this->cache->forget(self::key($audience, $accountId));

        return EmailCodeResult::Accepted;
    }

    public function outstanding(Audience $audience, string $accountId, \DateTimeImmutable $at): bool
    {
        $raw = $this->cache->get(self::key($audience, $accountId));

        if (! is_array($raw) || ! isset($raw['hash'], $raw['issued_at'])) {
            return false;
        }

        return (int) ($raw['attempts'] ?? 0) < self::MAX_ATTEMPTS
            && $at->getTimestamp() - (int) $raw['issued_at'] <= self::TTL_MINUTES * 60;
    }

    public function forget(Audience $audience, string $accountId): void
    {
        $this->cache->forget(self::key($audience, $accountId));
    }

    /**
     * @return list<int>
     */
    private function recentSends(Audience $audience, string $accountId, \DateTimeImmutable $at): array
    {
        $raw = $this->cache->get(self::sendsKey($audience, $accountId));

        if (! is_array($raw)) {
            return [];
        }

        $floor = $at->getTimestamp() - self::SEND_WINDOW_MINUTES * 60;
        $recent = [];

        foreach ($raw as $moment) {
            if (is_int($moment) && $moment > $floor) {
                $recent[] = $moment;
            }
        }

        return $recent;
    }

    private static function key(Audience $audience, string $accountId): string
    {
        return sprintf('two_factor:email_code:%s:%s', $audience->value, $accountId);
    }

    private static function sendsKey(Audience $audience, string $accountId): string
    {
        return sprintf('two_factor:email_sends:%s:%s', $audience->value, $accountId);
    }
}

<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Account;

use Illuminate\Contracts\Cache\Repository;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\TotpStepGuard;
use Vakproef\Shared\Domain\Account\TotpVerifier;

/**
 * One cache key per step, added rather than written: an add that answers false is a
 * step somebody already spent.
 *
 * Per step and not "the last step" on purpose. A code from the previous window and a
 * code from the next one can both be valid at the same moment, and a single high-water
 * mark would refuse the second one for no reason a person could understand. Per-step
 * keys are also atomic in every store the instance runs, which a read-then-write is not.
 *
 * The TTL is longer than the window: a key that expires while its code is still inside
 * the drift window is a replay that gets in.
 */
final readonly class CacheTotpStepGuard implements TotpStepGuard
{
    public function __construct(private Repository $cache) {}

    public function claim(Audience $audience, string $accountId, int $step, \DateTimeImmutable $at): bool
    {
        $seconds = (TotpVerifier::DRIFT_STEPS * 2 + 2) * TotpVerifier::STEP_SECONDS;

        return $this->cache->add(
            sprintf('two_factor:totp_step:%s:%s:%d', $audience->value, $accountId, $step),
            $at->getTimestamp(),
            $seconds,
        );
    }
}

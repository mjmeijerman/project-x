<?php

declare(strict_types=1);

namespace App\Support;

use Vakproef\Shared\Application\Outbox\RelayReport;
use Vakproef\Shared\Domain\Exception\RelayedFactRefused;

/**
 * A relay that ran inside a request: the refusal is the caller's to show.
 *
 * A relay marks a row that failed and moves on to the next one, which is right for a
 * scheduler and useless for the person looking at the screen. The in-request hops are
 * the ones where somebody is waiting for an answer, so a row that failed there becomes
 * the sentence and the code the refusal was recorded with - the same pair a direct call
 * would have thrown, which is why the panel shows one sentence per refusal no matter
 * which hop refused it.
 */
final class RelayedRefusal
{
    private function __construct() {}

    public static function of(RelayReport $report): ?RelayedFactRefused
    {
        $failure = $report->firstFailure;

        if ($failure === null) {
            return null;
        }

        return RelayedFactRefused::because($failure->reason, $failure->code);
    }
}

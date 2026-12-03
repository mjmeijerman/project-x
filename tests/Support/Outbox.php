<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\Artisan;

/**
 * Drains a context's outbox, however many messages are in it.
 *
 * `catalog:outbox:relay` publishes at most 100 messages per run. A test that calls it
 * once is a test that passes on its own and fails in a suite where earlier tests left a
 * backlog: the message it cares about is still pending, and the projection it inspects
 * holds whatever the older messages said. Draining until the command reports nothing
 * published is what "relay the outbox" means; the limit is a production guard, not a
 * promise to a test.
 */
final class Outbox
{
    public static function drain(string $command): int
    {
        $published = 0;

        for ($run = 0; $run < 100; $run++) {
            Artisan::call($command);

            preg_match('/(\d+) message\(s\)/', Artisan::output(), $matches);
            $count = (int) ($matches[1] ?? 0);

            $published += $count;

            if ($count === 0) {
                return $published;
            }
        }

        return $published;
    }
}

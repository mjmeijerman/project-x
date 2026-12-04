<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Outbox;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Vakproef\Shared\Domain\Id;

/**
 * Re-opens one finished row, because a person decided it is worth another try.
 *
 * The scheduler never touches a finished row - no automatic resurrection, no "it might
 * have been a transient thing after all" - so the only way back is a click, and that
 * click moves exactly one row. The attempt count and the reason stay: the row is being
 * tried again, not forgotten, and an operator re-opening it a second time should see
 * that it already burned six attempts.
 *
 * It lives here, and not in the panel, because the panel reads five tables and writes
 * none of them: each context re-opens its own row through its own relay, which passes
 * its own table in.
 */
final readonly class OutboxReopening
{
    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $table
     */
    public function reopen(Builder $table, Id $eventId): bool
    {
        $id = $eventId->toString();
        $row = $table->getModel()->newQuery()->find($id);

        if (! $row instanceof Model) {
            return false;
        }

        if ($row->getAttribute('status') === OutboxOutcome::DISPATCHED) {
            return false;
        }

        $table->getModel()->newQuery()->whereKey($id)->update([
            'status' => OutboxOutcome::PENDING,
            'failed_at' => null,
        ]);

        Log::info('outbox: {event} re-opened by hand, {attempts} attempt(s) so far', [
            'event' => (string) $row->getAttribute('event_name'),
            'attempts' => (int) $row->getAttribute('attempts'),
        ]);

        return true;
    }
}

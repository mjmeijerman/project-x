<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every outbox gets a monotonic sequence, and the relays sort on it instead of on the
 * clock.
 *
 * `occurred_at` is a business timestamp with one-second resolution: two facts written to
 * the same field inside one second carried the same value, so the relay's order was the
 * database's whim and the last writer won by luck. The order an aggregate recorded its
 * facts in is the order they must apply in, and insertion order is that order - a plain
 * auto-incrementing big integer says so without consulting a clock.
 *
 * `occurred_at` stays: it is still what a consumer means by "when did this happen".
 *
 * The backfill is the honest part. A table that already holds rows gets its sequence in
 * the order the rows appear to have been written - `occurred_at`, then `event_id` as the
 * only tiebreaker a uuid can offer. On a table written within one second that is not
 * necessarily the true insertion order, and nothing in the row can recover it; from this
 * migration on, the column is the answer.
 */
return new class extends Migration
{
    /**
     * @var list<array{connection: string, table: string}>
     */
    private const OUTBOXES = [
        ['connection' => 'enrollment', 'table' => 'outbox_messages'],
        ['connection' => 'catalog', 'table' => 'catalog_outbox_messages'],
        ['connection' => 'certification', 'table' => 'certification_outbox_messages'],
        ['connection' => 'trainee', 'table' => 'trainee_outbox_messages'],
        ['connection' => 'shared', 'table' => 'shared_outbox_messages'],
    ];

    public function up(): void
    {
        foreach (self::OUTBOXES as ['connection' => $connection, 'table' => $table]) {
            Schema::connection($connection)->table($table, function (Blueprint $blueprint): void {
                $blueprint->unsignedBigInteger('sequence')->nullable();
            });

            $this->backfill($connection, $table);

            Schema::connection($connection)->table($table, function (Blueprint $blueprint): void {
                $blueprint->unique('sequence');
            });

            // Auto-increment, not a counter table: MariaDB is the one place that can hand
            // out a number that is both unique and increasing under concurrent writers,
            // which is exactly what "the order the facts were recorded" means.
            DB::connection($connection)->statement(sprintf(
                'alter table `%s` modify `sequence` bigint unsigned not null auto_increment',
                $table,
            ));
        }
    }

    public function down(): void
    {
        foreach (self::OUTBOXES as ['connection' => $connection, 'table' => $table]) {
            Schema::connection($connection)->table($table, function (Blueprint $blueprint): void {
                $blueprint->dropUnique(['sequence']);
                $blueprint->dropColumn('sequence');
            });
        }
    }

    private function backfill(string $connection, string $table): void
    {
        $rows = DB::connection($connection)
            ->table($table)
            ->orderBy('occurred_at')
            ->orderBy('event_id')
            ->pluck('event_id');

        $sequence = 1;

        foreach ($rows as $eventId) {
            DB::connection($connection)->table($table)->where('event_id', $eventId)->update(['sequence' => $sequence]);

            $sequence++;
        }
    }
};

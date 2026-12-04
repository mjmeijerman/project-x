<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every outbox learns when a message was given up on.
 *
 * `pending` and `dispatched` were the whole vocabulary, so a message that could never be
 * published had nowhere to be: it stayed pending with an ever-climbing attempt count and
 * was retried by a scheduler that had no way to know better. `failed` is the third state,
 * and `failed_at` is when it got there - nullable, because a row that is pending or
 * dispatched has no such moment.
 *
 * Additive on purpose: no existing row changes meaning, and `pending` still means "will
 * be tried again". A row that a person re-opens goes back to `pending` with this column
 * empty and its attempt count kept.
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
            if (Schema::connection($connection)->hasColumn($table, 'failed_at')) {
                continue;
            }

            Schema::connection($connection)->table($table, function (Blueprint $blueprint): void {
                $blueprint->timestamp('failed_at')->nullable()->after('last_error');
            });
        }
    }

    public function down(): void
    {
        foreach (self::OUTBOXES as ['connection' => $connection, 'table' => $table]) {
            if (! Schema::connection($connection)->hasColumn($table, 'failed_at')) {
                continue;
            }

            Schema::connection($connection)->table($table, function (Blueprint $blueprint): void {
                $blueprint->dropColumn('failed_at');
            });
        }
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two nullable moments on both account tables: when the access was taken away, and when
 * the person behind it was removed.
 *
 * Additive on purpose - two nullable columns, no backfill, no rewrite of a row that
 * existed before this deploy. A row with both null is an account as it always was, so
 * the deploy itself changes nobody's ability to sign in.
 *
 * They are not soft-delete columns shared with Eloquent's trait: "revoked" and "deleted"
 * are two different answers (the second implies the first), and a `deleted_at` that a
 * framework scope interprets on its own is how "the row must stay readable" quietly
 * becomes "the row is gone from every query".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('shared')->table('admin_users', function (Blueprint $table): void {
            $table->timestamp('revoked_at')->nullable()->index()->after('password');
            $table->timestamp('deleted_at')->nullable()->index()->after('revoked_at');
        });

        Schema::connection('trainee')->table('trainees', function (Blueprint $table): void {
            $table->timestamp('revoked_at')->nullable()->index()->after('status');
            $table->timestamp('deleted_at')->nullable()->index()->after('revoked_at');
        });
    }

    public function down(): void
    {
        Schema::connection('trainee')->table('trainees', function (Blueprint $table): void {
            $table->dropColumn(['revoked_at', 'deleted_at']);
        });

        Schema::connection('shared')->table('admin_users', function (Blueprint $table): void {
            $table->dropColumn(['revoked_at', 'deleted_at']);
        });
    }
};

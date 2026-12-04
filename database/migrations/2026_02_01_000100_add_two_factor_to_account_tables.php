<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The second factor, on both account tables and nowhere else.
 *
 * Additive on purpose: four nullable columns, no backfill, no rewrite of a row that
 * existed before this deploy. An account with `two_factor_method` null is an account
 * that has not enrolled yet, which is a state the sign-in path has an answer for - so
 * the deploy itself changes nobody's ability to sign in until they meet the new step.
 *
 * - `two_factor_method`   which door the account chose: `app` or `email`.
 * - `two_factor_secret`   the TOTP secret, through Laravel's `encrypted` cast: a
 *                         database dump is not a list of working authenticators.
 * - `two_factor_confirmed_at` when the account proved the clock agrees (app) or typed
 *                         the mailed code (email). Enrolment is not enrolment until it
 *                         has a moment.
 * - `two_factor_recovery_codes` the ten single-use codes, hashed, JSON. They live on
 *                         the row because they are a property of the factor: clearing
 *                         the factor clears them in the same UPDATE.
 *
 * The e-mail codes and the `pending_2fa` state are cache entries with a TTL and the
 * account id in the key; nothing about them belongs in a schema.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const COLUMNS = ['two_factor_method', 'two_factor_secret', 'two_factor_confirmed_at', 'two_factor_recovery_codes'];

    public function up(): void
    {
        Schema::connection('shared')->table('admin_users', function (Blueprint $table): void {
            $table->string('two_factor_method', 10)->nullable()->after('password');
            $table->text('two_factor_secret')->nullable()->after('two_factor_method');
            $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_secret');
            $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_confirmed_at');
        });

        Schema::connection('trainee')->table('trainees', function (Blueprint $table): void {
            $table->string('two_factor_method', 10)->nullable()->after('password');
            $table->text('two_factor_secret')->nullable()->after('two_factor_method');
            $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_secret');
            $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_confirmed_at');
        });
    }

    public function down(): void
    {
        Schema::connection('trainee')->table('trainees', function (Blueprint $table): void {
            $table->dropColumn(self::COLUMNS);
        });

        Schema::connection('shared')->table('admin_users', function (Blueprint $table): void {
            $table->dropColumn(self::COLUMNS);
        });
    }
};

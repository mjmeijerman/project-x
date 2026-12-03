<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two palettes instead of one, and a logo height an instance can set.
 *
 * `per_mode` is one JSON column and not twenty columns (light/dark x six colours),
 * on purpose: the set of tokens that may differ per mode is closed and validated in
 * ThemeTokens, and a sparse map describes exactly what was overridden without the
 * schema growing a column per token per mode forever. A column per token would make
 * "the operator changed one accent in dark mode" a migration.
 *
 * The admin locale rides along because it is the same kind of per-instance setting:
 * the panel's language is a preference of the admin account (ADR-0004: configuration
 * and data, never branching code).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('shared')->table('appearance', function (Blueprint $table): void {
            $table->json('per_mode')->nullable()->after('mode');
            $table->unsignedTinyInteger('logo_height')->default(48)->after('mode');
        });

        Schema::connection('shared')->table('admin_users', function (Blueprint $table): void {
            $table->string('locale', 5)->nullable()->after('password');
        });
    }

    public function down(): void
    {
        Schema::connection('shared')->table('appearance', function (Blueprint $table): void {
            $table->dropColumn(['per_mode', 'logo_height']);
        });

        Schema::connection('shared')->table('admin_users', function (Blueprint $table): void {
            $table->dropColumn('locale');
        });
    }
};

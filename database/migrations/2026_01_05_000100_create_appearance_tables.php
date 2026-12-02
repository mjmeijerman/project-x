<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The appearance of this instance, and the outbox of the shared layer.
 *
 * The theme is data for this instance, not configuration shared between customers
 * (ADR-0004): one row, keyed by the instance it belongs to, in the shared schema so
 * it sits next to the admin users and the translation overrides. No row means the
 * deployment renders the shipped THEME_* values, which is what keeps an existing
 * instance unchanged on the day this ships.
 *
 * A colour column is 7 characters because that is the whole grammar a token may
 * have: #rrggbb, validated before it is written (ThemeTokens) and again before it
 * is rendered.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('shared')->create('appearance', function (Blueprint $table): void {
            $table->id();
            $table->string('instance', 64)->unique();
            $table->string('brand');
            $table->string('logo')->nullable();
            $table->string('primary', 7);
            $table->string('secondary', 7);
            $table->string('accent', 7);
            $table->string('success', 7);
            $table->string('warning', 7);
            $table->string('danger', 7);
            $table->string('font_stack', 32);
            $table->unsignedTinyInteger('radius');
            $table->string('density', 20);
            $table->string('mode', 10);
            $table->timestamps();
        });

        Schema::connection('shared')->create('shared_outbox_messages', function (Blueprint $table): void {
            $table->uuid('event_id')->primary();
            $table->string('event_name');
            $table->json('payload');
            $table->timestamp('occurred_at');
            $table->uuid('correlation_id')->nullable()->index();
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('shared')->dropIfExists('shared_outbox_messages');
        Schema::connection('shared')->dropIfExists('appearance');
    }
};

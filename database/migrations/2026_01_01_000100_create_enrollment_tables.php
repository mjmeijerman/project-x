<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The enrollment context owns its schema: its own connection, no foreign key into
 * another schema (contexts talk through events, not joins - ADR-0004).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('enrollment')->create('enrollments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('learner_id')->index();
            $table->uuid('course_id')->index();
            $table->string('status', 20);
            $table->json('curriculum');
            $table->json('prerequisites');
            $table->timestamp('enrolled_at');
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('completed_lesson_count')->nullable();
            $table->timestamps();
        });

        Schema::connection('enrollment')->create('enrollment_progress', function (Blueprint $table): void {
            $table->id();
            $table->uuid('enrollment_id')->index();
            $table->uuid('lesson_id');
            $table->timestamp('completed_at');
            $table->unique(['enrollment_id', 'lesson_id']);
        });

        Schema::connection('enrollment')->create('outbox_messages', function (Blueprint $table): void {
            $table->uuid('event_id')->primary();
            $table->string('event_name');
            $table->json('payload');
            $table->timestamp('occurred_at');
            $table->uuid('correlation_id')->nullable()->index();
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::connection('enrollment')->create('processed_events', function (Blueprint $table): void {
            $table->uuid('event_id')->primary();
            $table->timestamp('processed_at');
        });
    }

    public function down(): void
    {
        Schema::connection('enrollment')->dropIfExists('processed_events');
        Schema::connection('enrollment')->dropIfExists('outbox_messages');
        Schema::connection('enrollment')->dropIfExists('enrollment_progress');
        Schema::connection('enrollment')->dropIfExists('enrollments');
    }
};

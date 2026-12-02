<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The certification context's schema: certificates, the number sequence, its outbox,
 * its dedupe table, and the course titles it hears from Catalog.
 *
 * Table names carry the context prefix because the local and test stacks put every
 * context in one database. No foreign key leaves this schema, and the learner and
 * course ids are values, not references (ADR-0004).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('certification')->create('certificates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('number', 32)->unique();
            $table->uuid('learner_id')->index();
            $table->string('learner_name', 120);
            $table->uuid('course_id')->index();
            $table->string('course_title', 255)->nullable();
            $table->timestamp('issued_at');
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoke_reason', 255)->nullable();

            // One certificate per learner per course. A revoke keeps the row, so a
            // second issue for the same pair is refused by the database as well.
            $table->unique(['learner_id', 'course_id']);
        });

        Schema::connection('certification')->create('certificate_sequences', function (Blueprint $table): void {
            $table->unsignedSmallInteger('year')->primary();
            $table->unsignedBigInteger('next_number')->default(1);
        });

        Schema::connection('certification')->create('certification_outbox_messages', function (Blueprint $table): void {
            $table->uuid('event_id')->primary();
            $table->string('event_name');
            $table->json('payload');
            $table->timestamp('occurred_at');
            $table->string('correlation_id')->nullable();
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::connection('certification')->create('certification_processed_events', function (Blueprint $table): void {
            $table->uuid('event_id')->primary();
            $table->timestamp('processed_at');
        });

        Schema::connection('certification')->create('certification_course_titles', function (Blueprint $table): void {
            $table->uuid('course_id')->primary();
            $table->string('title', 255);
            $table->uuid('source_event_id');
            $table->timestamp('updated_at');
        });
    }

    public function down(): void
    {
        Schema::connection('certification')->dropIfExists('certification_course_titles');
        Schema::connection('certification')->dropIfExists('certification_processed_events');
        Schema::connection('certification')->dropIfExists('certification_outbox_messages');
        Schema::connection('certification')->dropIfExists('certificate_sequences');
        Schema::connection('certification')->dropIfExists('certificates');
    }
};

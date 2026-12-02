<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The catalog context owns its schema: its own connection, no foreign key into
 * another schema (contexts talk through events, not joins - ADR-0004).
 *
 * Lesson positions are unique per course, which is what "contiguous from 1" stands
 * on in the database as well as in the aggregate.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('catalog')->create('courses', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 32)->unique();
            $table->string('title');
            $table->string('status', 20)->index();
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('created_at');
            $table->timestamp('published_at')->nullable();
            $table->timestamp('archived_at')->nullable();
        });

        Schema::connection('catalog')->create('course_lessons', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('course_id')->index();
            $table->string('title');
            $table->unsignedInteger('position');
            $table->unique(['course_id', 'position']);
        });

        Schema::connection('catalog')->create('course_prerequisites', function (Blueprint $table): void {
            $table->id();
            $table->uuid('course_id')->index();
            $table->uuid('lesson_id');
            $table->uuid('required_lesson_id');
            $table->unique(['course_id', 'lesson_id', 'required_lesson_id'], 'course_prerequisites_edge_unique');
        });

        Schema::connection('catalog')->create('catalog_outbox_messages', function (Blueprint $table): void {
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
        Schema::connection('catalog')->dropIfExists('catalog_outbox_messages');
        Schema::connection('catalog')->dropIfExists('course_prerequisites');
        Schema::connection('catalog')->dropIfExists('course_lessons');
        Schema::connection('catalog')->dropIfExists('courses');
    }
};

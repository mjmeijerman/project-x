<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What Enrollment needs to grade a quiz and to show a lesson, projected from Catalog's
 * facts into Enrollment's own schema: the lesson content, the question sets, and the
 * attempts a trainee made.
 *
 * The correct option is stored here because grading happens here, and the learner's
 * page is rendered from a query that never selects it before a submit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('enrollment')->create('enrollment_course_content', function (Blueprint $table): void {
            $table->uuid('course_id')->primary();
            $table->json('title');
            $table->json('summary');
            $table->unsignedInteger('version')->default(0);
            $table->uuid('source_event_id');
            $table->timestamp('updated_at');
        });

        Schema::connection('enrollment')->create('enrollment_lesson_content', function (Blueprint $table): void {
            $table->id();
            $table->uuid('course_id')->index();
            $table->uuid('lesson_id');
            $table->unsignedSmallInteger('minutes')->nullable();
            $table->json('title');
            $table->json('body');
            $table->json('objectives');
            $table->json('done_when');
            $table->uuid('source_event_id');
            $table->timestamp('updated_at');
            $table->unique(['course_id', 'lesson_id']);
        });

        Schema::connection('enrollment')->create('enrollment_question_sets', function (Blueprint $table): void {
            $table->id();
            $table->uuid('course_id')->index();
            $table->string('owner_type', 10);
            $table->uuid('owner_id');
            $table->unsignedTinyInteger('pass_mark')->nullable();
            $table->json('questions');
            $table->unsignedInteger('version')->default(0);
            $table->uuid('source_event_id');
            $table->timestamp('updated_at');
            $table->unique(['owner_type', 'owner_id'], 'enrollment_question_sets_owner_unique');
        });

        Schema::connection('enrollment')->create('enrollment_attempts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('enrollment_id')->index();
            $table->string('owner_type', 10);
            $table->uuid('owner_id');
            $table->json('answers');
            $table->unsignedInteger('score_basis_points');
            $table->boolean('passed');
            $table->timestamp('recorded_at');
        });
    }

    public function down(): void
    {
        Schema::connection('enrollment')->dropIfExists('enrollment_attempts');
        Schema::connection('enrollment')->dropIfExists('enrollment_question_sets');
        Schema::connection('enrollment')->dropIfExists('enrollment_lesson_content');
        Schema::connection('enrollment')->dropIfExists('enrollment_course_content');
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The words of a course: one translations table for every locale-bearing field, its
 * minutes, and the questions a lesson and the final exam are made of.
 *
 * `catalog_translations` is the only place a localised value lives - a course title, a
 * lesson body, a question prompt, an option label - keyed by (entity type, entity id,
 * field, locale). Two columns would have meant two mechanisms, and a second place for
 * a half-translated course to hide.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('catalog')->create('catalog_translations', function (Blueprint $table): void {
            $table->id();
            $table->string('entity_type', 24);
            $table->uuid('entity_id');
            $table->string('field', 24);
            $table->string('locale', 5);
            $table->longText('value');
            $table->unique(['entity_type', 'entity_id', 'field', 'locale'], 'catalog_translations_value_unique');
        });

        Schema::connection('catalog')->table('course_lessons', function (Blueprint $table): void {
            $table->unsignedSmallInteger('minutes')->nullable()->after('title');
        });

        Schema::connection('catalog')->create('catalog_question_sets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('course_id')->index();
            // A set belongs to a lesson or to the course as its final exam.
            $table->string('owner_type', 10);
            $table->uuid('owner_id');
            $table->unsignedTinyInteger('pass_mark')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('created_at');
            $table->unique(['owner_type', 'owner_id'], 'catalog_question_sets_owner_unique');
        });

        Schema::connection('catalog')->create('catalog_questions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('set_id')->index();
            $table->unsignedInteger('position');
            $table->uuid('correct_option_id');
            $table->unique(['set_id', 'position']);
        });

        Schema::connection('catalog')->create('catalog_question_options', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('question_id')->index();
            $table->unsignedInteger('position');
            $table->unique(['question_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::connection('catalog')->dropIfExists('catalog_question_options');
        Schema::connection('catalog')->dropIfExists('catalog_questions');
        Schema::connection('catalog')->dropIfExists('catalog_question_sets');

        Schema::connection('catalog')->table('course_lessons', function (Blueprint $table): void {
            $table->dropColumn('minutes');
        });

        Schema::connection('catalog')->dropIfExists('catalog_translations');
    }
};

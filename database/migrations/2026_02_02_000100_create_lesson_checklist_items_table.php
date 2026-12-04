<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One learner's ticks on one lesson's checklist, in the Enrollment context.
 *
 * A tick belongs to a person, not to the markdown everyone reads, so it is stored per
 * enrollment and per lesson, keyed by the item's own text and never by its position.
 * The context owns the table: a checklist item names a lesson id it projected, not a row
 * in Catalog it could join to (ADR-0004).
 *
 * `checked` stores both answers on purpose. A missing row means "this learner has not
 * said anything", which falls back to the author's `- [x]`; a stored false means the
 * learner unticked an item the author had ticked, and their answer wins.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('enrollment')->create('lesson_checklist_items', function (Blueprint $table): void {
            $table->id();
            $table->uuid('enrollment_id')->index();
            $table->uuid('lesson_id');
            $table->string('item_key', 8);
            $table->boolean('checked');
            $table->timestamp('recorded_at');
            $table->unique(['enrollment_id', 'lesson_id', 'item_key']);
        });
    }

    public function down(): void
    {
        Schema::connection('enrollment')->dropIfExists('lesson_checklist_items');
    }
};

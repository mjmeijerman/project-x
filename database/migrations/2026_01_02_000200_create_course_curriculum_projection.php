<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Enrollment's projection of Catalog's curriculum, in Enrollment's own schema.
 *
 * This table is the boundary: it is filled only by relayed Catalog fact events and
 * read only by Enrollment. No foreign key into catalog.courses - the two schemas are
 * not guaranteed to be on the same server, and a join would make them one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('enrollment')->create('course_curriculum', function (Blueprint $table): void {
            $table->uuid('course_id')->primary();
            $table->unsignedInteger('version');
            $table->string('status', 20);
            $table->json('lessons');
            $table->json('prerequisites');
            $table->uuid('source_event_id');
            $table->timestamp('updated_at');
        });
    }

    public function down(): void
    {
        Schema::connection('enrollment')->dropIfExists('course_curriculum');
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The projection learns the course's title.
 *
 * A learner's course list is a list of names, not of uuids, and the title is the one
 * field of a course that no other Catalog fact carries: `course_drafted` is where it
 * enters the outbox. Nullable, because a curriculum projected before this migration
 * has a version and a lesson list but no name to go with it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('enrollment')->table('course_curriculum', function (Blueprint $table): void {
            $table->string('title')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::connection('enrollment')->table('course_curriculum', function (Blueprint $table): void {
            $table->dropColumn('title');
        });
    }
};

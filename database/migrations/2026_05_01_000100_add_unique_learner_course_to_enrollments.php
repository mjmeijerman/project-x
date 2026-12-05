<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PW-01: one learner, one course, one seat.
 *
 * The rule in the enrol command answers the caller who asks twice; this index answers the
 * two requests that arrive in the same second and both found the table empty. A rule
 * alone loses that race, and an index alone answers the loser with a 500 - the two
 * together are what makes "already enrolled" a named refusal instead of a second row.
 *
 * No partial index: a cancelled or withdrawn seat keeps its row, so the pair is unique
 * for the lifetime of the enrollment, and the aggregate is where a seat is revived if
 * that ever becomes a feature.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('enrollment')->table('enrollments', function (Blueprint $table): void {
            $table->unique(['learner_id', 'course_id'], 'enrollments_learner_id_course_id_unique');
        });
    }

    public function down(): void
    {
        Schema::connection('enrollment')->table('enrollments', function (Blueprint $table): void {
            $table->dropUnique('enrollments_learner_id_course_id_unique');
        });
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The name a certificate shows, stored as a snapshot on the enrollment.
 *
 * The default keeps the column non-null on a database that already holds rows: an
 * enrollment created before this migration can still complete, its certificate simply
 * carries no holder name (see docs/runbook.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('enrollment')->table('enrollments', function (Blueprint $table): void {
            $table->string('learner_name', 120)->default('')->after('learner_id');
        });
    }

    public function down(): void
    {
        Schema::connection('enrollment')->table('enrollments', function (Blueprint $table): void {
            $table->dropColumn('learner_name');
        });
    }
};

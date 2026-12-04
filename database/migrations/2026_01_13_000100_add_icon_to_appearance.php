<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The favicon on its own, next to the logo instead of derived from it.
 *
 * Nullable and additive, with no backfill. An existing instance answers exactly as it
 * did before this ships: no icon column value means "use the logo's square rendition",
 * and a deployment with no logo keeps the shipped icon. That is the whole upgrade path
 * (ADR-0005's rule, applied to a file instead of a colour).
 *
 * The old `icon-*` renditions on the public disk stay where they are. They are the
 * fallback this column falls back to, and the first save that uploads a favicon writes
 * `favicon-*` next to them without deleting anything: a rollback to the previous image
 * still finds its files, and a logo that is re-uploaded rewrites its own set. Cleaning
 * up the orphaned `icon-*` files is a one-off operator task (delete brand/<instance>/
 * icon-*.png once a favicon is uploaded), not something a request does behind an admin's
 * back - a save that silently deletes files is a save nobody can undo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('shared')->table('appearance', function (Blueprint $table): void {
            $table->string('icon')->nullable()->after('logo');
        });
    }

    public function down(): void
    {
        Schema::connection('shared')->table('appearance', function (Blueprint $table): void {
            $table->dropColumn('icon');
        });
    }
};

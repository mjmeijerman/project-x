<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The feature switches, one row per feature somebody has turned.
 *
 * No row means "nobody has decided", and the definition in the Feature enum answers -
 * which is why this table starts empty on a fresh instance instead of seeding two
 * defaults that a later code change would then have to migrate. The key is the enum's
 * value, so a row for a feature that no longer exists is dead data and not a typo that
 * silently switches something else.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('shared')->create('features', function (Blueprint $table): void {
            $table->string('key', 64)->primary();
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('shared')->dropIfExists('features');
    }
};

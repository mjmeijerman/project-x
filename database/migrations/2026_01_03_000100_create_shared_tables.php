<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The shared schema: what belongs to no bounded context.
 *
 * Admin users (one per instance) and translation overrides (ADR-0005). Both are
 * pinned to the "shared" connection, never to the default one, so a deploy that
 * gives every context its own schema keeps them apart too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('shared')->create('admin_users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::connection('shared')->create('translations', function (Blueprint $table): void {
            $table->id();
            $table->string('locale', 5);
            // Null means "no override": the lang file's value is what renders.
            $table->text('value')->nullable();
            $table->string('key', 191);
            $table->timestamps();
            $table->unique(['locale', 'key']);
        });
    }

    public function down(): void
    {
        Schema::connection('shared')->dropIfExists('translations');
        Schema::connection('shared')->dropIfExists('admin_users');
    }
};

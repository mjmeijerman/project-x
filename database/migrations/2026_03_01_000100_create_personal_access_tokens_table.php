<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The tokens an integration carries: one row per token, the hash only.
 *
 * On the shared connection, because a token belongs to the instance and not to a bounded
 * context - the same reason the account links live there. The morph is a *string* morph:
 * an admin's key is an auto-increment number and a learner's key is a uuid, and one table
 * has to serve both, so the id column is a char(36) that holds either.
 *
 * The plain token is never stored. Sanctum keeps a hash and hands the plain text to the
 * caller once, which is the whole point: a dump of this table is not a set of working tokens.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('shared')->create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->uuidMorphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('shared')->dropIfExists('personal_access_tokens');
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The single-use links for both doors: a new admin's set-password link, and the link a
 * forgotten password produces.
 *
 * On the shared connection, because an account link belongs to the instance. The hash
 * is unique - one row per link, so a second mail cannot be replied to twice - and the
 * index on (audience, email) is what revoking every link for one account reads.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('shared')->create('account_tokens', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('audience', 20);
            $table->string('email', 191);
            $table->char('token_hash', 64)->unique();
            $table->dateTime('expires_at');
            $table->dateTime('used_at')->nullable();
            $table->timestamps();

            $table->index(['audience', 'email']);
        });
    }

    public function down(): void
    {
        Schema::connection('shared')->dropIfExists('account_tokens');
    }
};

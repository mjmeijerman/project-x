<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The trainee context owns its schema: the accounts of the people who follow courses,
 * their invitations, and the outbox that tells Enrollment about a reserved seat.
 *
 * No foreign key into another schema (ADR-0004): the course and the enrollment are ids
 * this context carries, not rows it can join to.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('trainee')->create('trainees', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            // Null until the person holding the link has chosen one. There is no
            // temporary password anywhere: an account without a hash cannot be used.
            $table->string('password')->nullable();
            $table->string('status', 20)->index();
            // The hash, never the token: 64 hex characters of sha256.
            $table->string('invitation_token_hash', 64)->nullable()->unique();
            $table->timestamp('invitation_expires_at')->nullable();
            $table->timestamp('invited_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->uuid('course_id')->nullable()->index();
            $table->uuid('enrollment_id')->nullable()->index();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::connection('trainee')->create('trainee_outbox_messages', function (Blueprint $table): void {
            $table->uuid('event_id')->primary();
            $table->string('event_name');
            $table->json('payload');
            $table->timestamp('occurred_at');
            $table->uuid('correlation_id')->nullable()->index();
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('trainee')->dropIfExists('trainee_outbox_messages');
        Schema::connection('trainee')->dropIfExists('trainees');
    }
};

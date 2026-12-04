<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The per-year certificate number sequence goes.
 *
 * It existed to make the printed number gapless, so that the Nth number proved N issues.
 * That witness is the table: a certificate row is append-only (it is revoked, never
 * deleted), so the row set is the count, and the sequence was a second accounting number
 * on top of it - one that leaked how many certificates an instance had issued and, with
 * the numbers being consecutive, let anyone walk the public check page.
 *
 * The references issued from now on are random (see CertificateReference); the rows that
 * already carry a CERT-2026-000123 keep it, because a document someone holds cannot be
 * rewritten.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('certification')->dropIfExists('certificate_sequences');
    }

    public function down(): void
    {
        Schema::connection('certification')->create('certificate_sequences', function (Blueprint $table): void {
            $table->unsignedSmallInteger('year')->primary();
            $table->unsignedBigInteger('next_number')->default(1);
        });
    }
};

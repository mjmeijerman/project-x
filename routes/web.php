<?php

declare(strict_types=1);

use Credentia\Certification\Infrastructure\Http\CertificatePageController;
use Illuminate\Support\Facades\Route;

/*
 * The learner-facing shell. The theme tokens and the translations are injected
 * here, per instance, from configuration and the override table (ADR-0004/0005).
 */
Route::get('/', function () {
    return view('app');
});

/*
 * The public check of a certificate: anyone holding the number may open it, no login
 * and no javascript. An unknown or malformed number answers 404, which is the same
 * answer for a typo and for a number that was never issued.
 */
Route::get('/certificates/{number}', [CertificatePageController::class, 'show'])->name('certificates.show');

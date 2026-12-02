<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
 * The learner-facing shell. The theme tokens and the translations are injected
 * here, per instance, from configuration and the override table (ADR-0004/0005).
 */
Route::get('/', function () {
    return view('app');
});

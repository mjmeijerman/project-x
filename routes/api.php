<?php

declare(strict_types=1);

use Credentia\Enrollment\Infrastructure\Http\EnrollmentController;
use Illuminate\Support\Facades\Route;

/*
 * The JSON API. Same write path as everything else: the controller dispatches one
 * intent event and the chain does the rest.
 */
Route::middleware('auth')->group(function (): void {
    Route::post('/enrollments', [EnrollmentController::class, 'store'])->name('enrollments.store');

    Route::post('/enrollments/{enrollment}/lessons/{lesson}', [EnrollmentController::class, 'completeLesson'])
        ->whereUuid(['enrollment', 'lesson'])
        ->name('enrollments.lessons.complete');
});

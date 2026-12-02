<?php

declare(strict_types=1);

use Credentia\Catalog\Infrastructure\Http\CourseController;
use Credentia\Catalog\Infrastructure\Http\CourseQueryController;
use Credentia\Certification\Infrastructure\Http\CertificateRevocationController;
use Credentia\Enrollment\Infrastructure\Http\EnrollmentController;
use Illuminate\Support\Facades\Route;

/*
 * The JSON API. Same write path as everything else: the controller dispatches one
 * intent event and the chain does the rest. Reads are queries with no event at all.
 */
Route::middleware('auth')->group(function (): void {
    Route::post('/enrollments', [EnrollmentController::class, 'store'])->name('enrollments.store');

    Route::post('/enrollments/{enrollment}/lessons/{lesson}', [EnrollmentController::class, 'completeLesson'])
        ->whereUuid(['enrollment', 'lesson'])
        ->name('enrollments.lessons.complete');

    Route::post('/courses', [CourseController::class, 'store'])->name('courses.store');

    Route::post('/courses/{course}/lessons', [CourseController::class, 'addLesson'])
        ->whereUuid('course')
        ->name('courses.lessons.store');

    Route::post('/courses/{course}/publish', [CourseController::class, 'publish'])
        ->whereUuid('course')
        ->name('courses.publish');

    Route::post('/courses/{course}/archive', [CourseController::class, 'archive'])
        ->whereUuid('course')
        ->name('courses.archive');

    Route::get('/courses/{course}', [CourseQueryController::class, 'show'])
        ->whereUuid('course')
        ->name('courses.show');

    Route::post('/certificates/{certificate}/revoke', [CertificateRevocationController::class, 'store'])
        ->whereUuid('certificate')
        ->name('certificates.revoke');
});

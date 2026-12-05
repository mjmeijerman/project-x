<?php

declare(strict_types=1);

use App\Http\Middleware\ApiThrottle;
use App\Http\Middleware\EnsureApiAccountIsActive;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Support\ApiAbilities;
use Illuminate\Support\Facades\Route;
use Vakproef\Catalog\Infrastructure\Http\CourseController;
use Vakproef\Catalog\Infrastructure\Http\CourseQueryController;
use Vakproef\Certification\Infrastructure\Http\CertificateRevocationController;
use Vakproef\Enrollment\Infrastructure\Http\EnrollmentController;

/*
 * The JSON API. Same write path as everything else: the controller dispatches one
 * intent event and the chain does the rest. Reads are queries with no event at all.
 *
 * Token-only, in the same order on every route:
 *
 *   ForceJsonResponse         answers in JSON whether or not the caller said so, so an
 *                             unauthenticated script gets the 401 rather than the web's
 *                             302 to /login: the API has no login page to send it to.
 *   ApiThrottle               429 with Retry-After, counted before the token is looked at:
 *                             a caller with a token has a name and its own budget, a caller
 *                             without one only has an address and gets the smaller one, and
 *                             every caller has a ceiling per address besides. Written by
 *                             hand, and placed in front of authentication in the framework's
 *                             priority list - see the class.
 *   auth:sanctum              401 without a token, with an expired one, or with one that
 *                             was never issued - the three are indistinguishable, on
 *                             purpose.
 *   EnsureApiAccountIsActive   401 for a token whose account was revoked or removed. There
 *                             is no session to re-check, so this is where a revoked
 *                             account stops being able to call.
 *   abilities:...             the token's scope: 403 before a controller runs, for a token
 *                             that was not issued for this kind of work.
 *
 * What is left - may *this* account do it, and is this its own enrollment - is the
 * policy's, called from the controller, and it answers 403 or 404. A write route without
 * one of those five things is a route a test enumerates and fails on.
 */
/*
 * The JSON answer is forced as part of the `api` group rather than beside the header
 * below, because the framework's priority list decides the order: authentication is
 * ranked above anything it does not know, so a middleware listed here would run *after*
 * the 401 had already been turned into a redirect. Prepending to the group puts it in
 * front of the group's own entries, which is where the caller's missing Accept header
 * still matters (PW-05).
 */
Route::prependMiddlewareToGroup('api', ForceJsonResponse::class);

Route::middleware([ApiThrottle::class, 'auth:sanctum', EnsureApiAccountIsActive::class])->group(function (): void {
    // Reading a course is the one route without an ability: both account kinds may look,
    // and the policy is where that is written down.
    Route::get('/courses/{course}', [CourseQueryController::class, 'show'])
        ->whereUuid('course')
        ->name('courses.show');

    Route::middleware(ApiAbilities::middleware(ApiAbilities::ENROLLMENTS_WRITE))->group(function (): void {
        Route::post('/enrollments', [EnrollmentController::class, 'store'])->name('enrollments.store');

        Route::post('/enrollments/{enrollment}/lessons/{lesson}', [EnrollmentController::class, 'completeLesson'])
            ->whereUuid(['enrollment', 'lesson'])
            ->name('enrollments.lessons.complete');
    });

    Route::middleware(ApiAbilities::middleware(ApiAbilities::COURSES_WRITE))->group(function (): void {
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
    });

    Route::post('/certificates/{certificate}/revoke', [CertificateRevocationController::class, 'store'])
        ->whereUuid('certificate')
        ->middleware(ApiAbilities::middleware(ApiAbilities::CERTIFICATES_REVOKE))
        ->name('certificates.revoke');
});

<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\AdminLocaleController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\AppearanceSpecimenController;
use App\Http\Controllers\Auth\AdminInvitationController;
use App\Http\Controllers\Auth\AdminLogoutController;
use App\Http\Controllers\Auth\InvitationRequestController;
use App\Http\Controllers\Auth\RequestPasswordResetController;
use App\Http\Controllers\Auth\RestorePasswordController;
use App\Http\Controllers\Auth\TraineeLoginController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Auth\TwoFactorEnrolmentController;
use App\Http\Controllers\Auth\TwoFactorManagementController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\Learner\LearnerCourseController;
use App\Http\Controllers\Learner\LearnerExamController;
use App\Http\Controllers\Learner\LearnerLessonController;
use App\Http\Controllers\Learner\MyCertificatesController;
use App\Http\Controllers\Learner\MyCoursesController;
use App\Http\Controllers\LessonChecklistController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Vakproef\Certification\Infrastructure\Http\CertificatePageController;
use Vakproef\Shared\Domain\Theme\ThemeTokens;
use Vakproef\Shared\Domain\Translation\Locale;
use Vakproef\Shared\Infrastructure\Http\BrandLogoController;
use Vakproef\Shared\Infrastructure\Http\VisitorPreferences;
use Vakproef\Trainee\Infrastructure\Http\InvitationAcceptanceController;
use Vakproef\Trainee\Infrastructure\Http\InvitationResendController;

/*
 * The learner-facing shell. The theme tokens and the translations are injected
 * here, per instance, from configuration and the override table (ADR-0004/0005),
 * and the visitor's own language and mode come from their cookies.
 */
Route::get('/', LandingController::class)->name('home');

/*
 * The logo an instance uploaded, served from the disk it lives on.
 *
 * The route's constraints are the allow-list: one directory level, one of the five logo
 * rendition heights or the three favicon sizes, one of the three raster extensions, and
 * - for the favicon only - one SVG. Anything else is a 404 before a controller is built,
 * and an SVG *logo* has no route at all (ADR-0006).
 */
Route::get('/brand/{instance}/{file}', [BrandLogoController::class, 'show'])
    ->where('instance', '[a-z0-9_-]+')
    ->where('file', '(logo|icon)-(32|64|96|128|180)\.(png|jpg|webp)|favicon-(32|96|180)\.png|favicon\.svg')
    ->name('brand.logo');

/*
 * The public check of a certificate: anyone holding the reference may open it, no login
 * and no javascript. An unknown or malformed reference answers 404, which is the same
 * answer for a typo, for a number-shaped path and for a reference that was never issued.
 *
 * Throttled on purpose: the references are random (CERT-2026-7F6K-9QX2, ~39 bits), so
 * the only cheap way to find one is to ask for many - 30 a minute per IP, 429 past it,
 * which the operator can tell apart from a typo in the access log.
 */
Route::get('/certificates/{number}', [CertificatePageController::class, 'show'])
    ->middleware('throttle:30,1')
    ->name('certificates.show');

/*
 * Two preferences, no javascript: the shell posts a value and the server writes the
 * cookie the next page is rendered from.
 *
 * These are closures on purpose. A visitor's language or mode is not a domain write:
 * nothing is recorded, no aggregate changes and no other context has an opinion, so
 * there is no intent event to dispatch and no command to own a transaction. Putting
 * a controller here would mean a write action that dispatches no event, which is
 * exactly what the write-path test refuses.
 */
Route::post('/preferences/locale', function (Request $request): RedirectResponse {
    $locale = $request->string('locale')->toString();

    // A locale the instance does not ship is a request the caller made up, not a hint.
    abort_unless(in_array($locale, Locale::SHIPPED, true), 422);

    $request->session()->put(VisitorPreferences::LOCALE_SESSION, $locale);

    return redirect()->back()->withCookie(
        cookie()->forever(VisitorPreferences::LOCALE_COOKIE, $locale),
    );
})->name('preferences.locale');

Route::post('/preferences/theme', function (Request $request): RedirectResponse {
    $mode = $request->string('mode')->toString();

    // The third value is "whatever my operating system says", which is a real choice
    // and not a missing one: it is what the shipped instance starts from.
    abort_unless(in_array($mode, ThemeTokens::DEFAULT_MODES, true), 422);

    return redirect()->back()->withCookie(
        cookie()->forever(VisitorPreferences::THEME_COOKIE, $mode),
    );
})->name('preferences.theme');

/*
 * The admin's language. Scoped to the panel's guard: a trainee has no admin account and
 * nothing to remember here.
 */
Route::post('/admin/locale', AdminLocaleController::class)
    ->middleware(['web', 'auth:admin'])
    ->name('admin.locale');

/*
 * The specimen's own document (ADR-0007).
 *
 * The appearance preview is the shell, and the shell is a page: this route returns that
 * page and nothing else, so the panel's CSS and the shell's CSS never meet and the
 * specimen is measured against a learner's width instead of the admin's window. The
 * settings page embeds it twice, at 375 and 1280 pixels.
 *
 * Behind the panel's own guard and its second factor, because what it renders is the
 * admin's own sheet, not a public page: the tokens are public, the tool is not.
 */
Route::get('/beheerder/weergave-voorbeeld', AppearanceSpecimenController::class)
    ->middleware(['auth:admin', 'two-factor'])
    ->name('appearance.specimen');

/*
 * The trainee's way in.
 *
 * The invitation link is public by nature - it is the token that proves who may use it -
 * and the page it opens is the only place a trainee ever chooses a password. Nothing
 * here mails a password and nothing here accepts one twice: the aggregate decides.
 *
 * The resend route sits above the token route so that "opnieuw" is a word and not a
 * token somebody happens to have. Its form is on the page a dead link opens.
 *
 * The front door's one action opens /aanmelden: the same form, on a page that explains how
 * an invitation arrives. Public on purpose - the landing page must not point at anything a
 * visitor cannot open, and "my link expired" has no other door.
 */
Route::get('/aanmelden', [InvitationRequestController::class, 'show'])->name('trainee.invitation.request');
// Three resends a minute, per caller, and its own limiter name: an unnamed throttle:3,1
// shares one counter with every other throttled route in the group, so a form that refuses
// once would spend somebody else's budget (PW-02).
Route::post('/uitnodiging/opnieuw', [InvitationResendController::class, 'store'])
    ->middleware('throttle:3,1,invitation-resend')
    ->name('trainee.invitation.resend');
Route::get('/uitnodiging/{token}', [InvitationAcceptanceController::class, 'show'])->name('trainee.invitation.show');
Route::post('/uitnodiging/{token}', [InvitationAcceptanceController::class, 'accept'])->name('trainee.invitation.accept');

Route::get('/login', [TraineeLoginController::class, 'show'])->name('login');
Route::post('/login', [TraineeLoginController::class, 'store'])->name('login.attempt');

/*
 * A forgotten password, for either door.
 *
 * One form, one reply sentence, two guards: which account owns the address is decided
 * after the form is posted and never shown back to the visitor. The link it mails is
 * single-use and dies on the page it opens.
 */
Route::get('/wachtwoord-vergeten', [RequestPasswordResetController::class, 'show'])->name('password.request.show');
Route::post('/wachtwoord-vergeten', [RequestPasswordResetController::class, 'send'])->name('password.request.send');
Route::get('/wachtwoord-herstellen/{token}', [RestorePasswordController::class, 'show'])->name('password.reset.show');
Route::post('/wachtwoord-herstellen/{token}', [RestorePasswordController::class, 'store'])->name('password.reset.store');

/*
 * The link a new admin gets. Choosing a password here is the only way that account
 * becomes usable; the panel's own login page is where it ends.
 */
Route::get('/uitnodiging-beheerder/{token}', [AdminInvitationController::class, 'show'])->name('admin.invitation.show');
Route::post('/uitnodiging-beheerder/{token}', [AdminInvitationController::class, 'store'])->name('admin.invitation.store');
Route::get('/uitnodiging-beheerder', fn () => to_route('password.request.show'))->name('admin.invitation.problem');

/*
 * "Inloggen als" and the way back. A panel session starts it; the learner shell shows
 * the banner that ends it. Both ends regenerate the session, and the panel refuses
 * while the banner is up, so a borrowed session is a dead end for admin actions.
 */
Route::middleware('auth:admin')->group(function (): void {
    Route::post('/beheerder/inloggen-als/{trainee}', [ImpersonationController::class, 'start'])->name('admin.impersonate.start');
});

// POST only (PW-04): ending a borrowed session changes who is signed in, so it is a
// write and not a link. A GET here was an <img src> or a prefetch away from ending an
// admin's session, and the banner in the learner shell already posts a token with it.
Route::post('/beheerder/terug-naar-beheer', [ImpersonationController::class, 'stop'])->name('admin.impersonate.stop');

/*
 * The two ways out, and both end at the front door of the product.
 *
 * Signing out is not a failure: the login page at the moment somebody asked to leave
 * tells them to prove themselves again. So both doors answer `/`, and neither throws
 * the other door's sign-in away - one browser holds two, and leaving one is not leaving
 * both. The panel's URL and route name stay Filament's own, because the topbar's logout
 * form posts to them; only the answer changes.
 */
Route::post('/admin/logout', AdminLogoutController::class)
    ->middleware('auth:admin')
    ->name('filament.admin.auth.logout');
/*
 * The second factor.
 *
 * One set of pages for both doors: the session already says which account is halfway and
 * which guard it belongs to, so the panel and the learner shell share the challenge, the
 * enrolment and the recovery codes instead of growing two of each. Nothing here is
 * behind auth - a person in the middle of signing in is not signed in yet - and the
 * pages that write are throttled, because a six-digit code is worth guessing.
 *
 * Each throttle carries its own name. Laravel's unnamed limiter buckets every throttled
 * route of a domain under one key per client, so without a name a person who guessed a
 * recovery code ten times would also be locked out of the page that types the ordinary
 * one, and the browser journey would spend the login form's budget on the challenge.
 */
Route::prefix('twee-factor')->name('two_factor.')->group(function (): void {
    Route::get('/', [TwoFactorChallengeController::class, 'show'])->name('show');
    Route::post('/', [TwoFactorChallengeController::class, 'verify'])->middleware('throttle:10,1,two-factor')->name('verify');
    Route::post('/opnieuw', [TwoFactorChallengeController::class, 'resend'])->middleware('throttle:3,15,two-factor-resend')->name('resend');
    Route::get('/herstel', [TwoFactorChallengeController::class, 'showRecovery'])->name('recovery');
    Route::post('/herstel', [TwoFactorChallengeController::class, 'recover'])->middleware('throttle:10,1,two-factor-recovery')->name('recovery.verify');

    Route::get('/instellen', [TwoFactorEnrolmentController::class, 'choose'])->name('enrol.choose');
    Route::post('/instellen/app', [TwoFactorEnrolmentController::class, 'startApp'])->name('enrol.app');
    Route::get('/instellen/app', [TwoFactorEnrolmentController::class, 'showApp'])->name('enrol.app.show');
    Route::get('/instellen/qr.svg', [TwoFactorEnrolmentController::class, 'qr'])->name('enrol.qr');
    Route::post('/instellen/email', [TwoFactorEnrolmentController::class, 'startEmail'])->name('enrol.email');
    Route::get('/instellen/email', [TwoFactorEnrolmentController::class, 'showEmail'])->name('enrol.email.show');
    Route::post('/instellen/bevestigen', [TwoFactorEnrolmentController::class, 'confirm'])->middleware('throttle:10,1,two-factor-enrol')->name('enrol.confirm');
    Route::post('/klaar', [TwoFactorEnrolmentController::class, 'finish'])->name('finish');

    // Switching the method needs a session that already passed the factor, on either
    // door: the current code is the proof that the person switching is the person.
    Route::middleware('auth:admin,trainee')->group(function (): void {
        Route::get('/wijzigen', [TwoFactorManagementController::class, 'show'])->name('manage');
        Route::post('/wijzigen', [TwoFactorManagementController::class, 'verify'])->middleware('throttle:10,1,two-factor-manage')->name('manage.verify');
    });
});

Route::post('/logout', [TraineeLoginController::class, 'destroy'])->middleware('auth:trainee')->name('logout');

/*
 * The learner shell. Every route here needs the trainee guard, and every query behind
 * it takes the learner id from the session: the pages cannot be asked about somebody
 * else's course, because the only account they can name is the one that is signed in.
 */
Route::middleware(['auth:trainee', 'two-factor:trainee'])->group(function (): void {
    Route::get('/mijn-cursussen', [MyCoursesController::class, 'index'])->name('learner.courses.index');
    Route::get('/mijn-cursussen/{course}', [LearnerCourseController::class, 'show'])
        ->whereUuid('course')
        ->name('learner.courses.show');
    // One lesson on its own page. The number is a position in the curriculum, because that
    // is how a trainee talks about a course; the page refuses a position that is not open
    // yet with the order rule's own sentence, never with a redirect.
    Route::get('/mijn-cursussen/{course}/les/{lesson}', [LearnerLessonController::class, 'show'])
        ->whereUuid('course')
        ->whereNumber('lesson')
        ->name('learner.lessons.show');
    Route::post('/mijn-cursussen/{course}/lessen/{lesson}', [LearnerCourseController::class, 'completeLesson'])
        ->whereUuid('course')
        ->whereUuid('lesson')
        ->name('learner.lessons.complete');
    Route::post('/mijn-cursussen/{course}/lessen/{lesson}/quiz', [LearnerCourseController::class, 'attemptLessonQuiz'])
        ->whereUuid('course')
        ->whereUuid('lesson')
        ->name('learner.lessons.quiz');
    // One task item of one lesson's checklist: the checkbox is a form submit, and the item
    // is named by the key its own text gave it, so an item inserted above it moves nothing.
    Route::post('/mijn-cursussen/{course}/les/{lesson}/checklist/{item}', [LessonChecklistController::class, 'toggle'])
        ->whereUuid('course')
        ->whereNumber('lesson')
        ->where('item', '[0-9a-f]{8}')
        ->name('learner.checklist.toggle');
    // Verwijderen: the learner takes their own seat away. A POST, not a delete verb, so a
    // link cannot do it and a form always shows the sentence it is about to confirm.
    Route::post('/mijn-cursussen/{course}/verwijderen', [LearnerCourseController::class, 'withdraw'])
        ->whereUuid('course')
        ->name('learner.courses.withdraw');
    Route::get('/mijn-cursussen/{course}/examen', [LearnerExamController::class, 'show'])
        ->whereUuid('course')
        ->name('learner.exam.show');
    Route::post('/mijn-cursussen/{course}/examen', [LearnerExamController::class, 'attempt'])
        ->whereUuid('course')
        ->name('learner.exam.attempt');
    Route::get('/mijn-certificaten', [MyCertificatesController::class, 'index'])->name('learner.certificates.index');
});

<?php

declare(strict_types=1);

use Credentia\Certification\Infrastructure\Http\CertificatePageController;
use Credentia\Shared\Domain\Theme\Palette;
use Credentia\Shared\Domain\Translation\Locale;
use Credentia\Shared\Infrastructure\Http\VisitorPreferences;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
 * The learner-facing shell. The theme tokens and the translations are injected
 * here, per instance, from configuration and the override table (ADR-0004/0005),
 * and the visitor's own language and mode come from their cookies.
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

    abort_unless(in_array($mode, Palette::MODES, true), 422);

    return redirect()->back()->withCookie(
        cookie()->forever(VisitorPreferences::THEME_COOKIE, $mode),
    );
})->name('preferences.theme');

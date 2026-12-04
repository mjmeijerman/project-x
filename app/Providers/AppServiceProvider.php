<?php

declare(strict_types=1);

namespace App\Providers;

use App\Filament\Support\CertificateRules;
use App\Filament\Support\CourseRules;
use App\Models\ApiToken;
use App\Support\OnePersonOneSession;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // What the aggregate allows, cached for one request only: the panel asks it per
        // row and per action, and a stale answer after a write would hide a wrong action.
        $this->app->scoped(CourseRules::class);
        $this->app->scoped(CertificateRules::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // One token table for both account kinds, on the shared connection: see ApiToken.
        Sanctum::usePersonalAccessTokenModel(ApiToken::class);

        // One person, one sign-in: the same password opens every door that person holds a
        // role on, so the second door is not a second login form.
        Event::listen(Login::class, OnePersonOneSession::class);
    }
}

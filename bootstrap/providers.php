<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\HorizonServiceProvider;
use Vakproef\Catalog\Infrastructure\CatalogServiceProvider;
use Vakproef\Certification\Infrastructure\CertificationServiceProvider;
use Vakproef\Enrollment\Infrastructure\EnrollmentServiceProvider;
use Vakproef\Shared\Infrastructure\SharedServiceProvider;
use Vakproef\Trainee\Infrastructure\TraineeServiceProvider;

return [
    AppServiceProvider::class,
    // The messaging core comes first: every context provider resolves the command
    // bus and the event dispatcher from here, and the panel provider reads the theme
    // and the translator this one binds.
    SharedServiceProvider::class,
    // Catalog publishes the curriculum; Enrollment projects it. The order matters
    // only in one place: Enrollment's global Outbox binding stays the default, and
    // Catalog binds its own contextually (see CatalogServiceProvider).
    CatalogServiceProvider::class,
    EnrollmentServiceProvider::class,
    // Certification hears a finished enrollment only through the outbox, and is wired
    // after both contexts for that reason: it binds nothing they resolve.
    CertificationServiceProvider::class,
    // Trainees: their own guard, their own schema, and an outbox Enrollment reads
    // so a reserved seat becomes an enrollment without a call across contexts.
    TraineeServiceProvider::class,
    HorizonServiceProvider::class,
    // The admin panel last: it consumes what the providers above bind (theme tokens,
    // translations, the event dispatcher its actions use).
    AdminPanelProvider::class,
];

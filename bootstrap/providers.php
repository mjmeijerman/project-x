<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\HorizonServiceProvider;
use Credentia\Catalog\Infrastructure\CatalogServiceProvider;
use Credentia\Certification\Infrastructure\CertificationServiceProvider;
use Credentia\Enrollment\Infrastructure\EnrollmentServiceProvider;
use Credentia\Shared\Infrastructure\SharedServiceProvider;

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
    HorizonServiceProvider::class,
    // The admin panel last: it consumes what the providers above bind (theme tokens,
    // translations, the event dispatcher its actions use).
    AdminPanelProvider::class,
];

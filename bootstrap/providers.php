<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Providers\HorizonServiceProvider;
use Credentia\Catalog\Infrastructure\CatalogServiceProvider;
use Credentia\Enrollment\Infrastructure\EnrollmentServiceProvider;
use Credentia\Shared\Infrastructure\SharedServiceProvider;

return [
    AppServiceProvider::class,
    // The messaging core comes first: every context provider resolves the command
    // bus and the event dispatcher from here.
    SharedServiceProvider::class,
    // Catalog publishes the curriculum; Enrollment projects it. The order matters
    // only in one place: Enrollment's global Outbox binding stays the default, and
    // Catalog binds its own contextually (see CatalogServiceProvider).
    CatalogServiceProvider::class,
    EnrollmentServiceProvider::class,
    HorizonServiceProvider::class,
];

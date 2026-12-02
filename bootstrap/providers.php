<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Providers\HorizonServiceProvider;
use Credentia\Enrollment\Infrastructure\EnrollmentServiceProvider;
use Credentia\Shared\Infrastructure\SharedServiceProvider;

return [
    AppServiceProvider::class,
    // The messaging core comes first: every context provider resolves the command
    // bus and the event dispatcher from here.
    SharedServiceProvider::class,
    EnrollmentServiceProvider::class,
    HorizonServiceProvider::class,
];

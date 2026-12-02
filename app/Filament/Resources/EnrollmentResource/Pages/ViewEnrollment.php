<?php

declare(strict_types=1);

namespace App\Filament\Resources\EnrollmentResource\Pages;

use App\Filament\Resources\EnrollmentResource;
use Filament\Resources\Pages\ViewRecord;

final class ViewEnrollment extends ViewRecord
{
    protected static string $resource = EnrollmentResource::class;
}

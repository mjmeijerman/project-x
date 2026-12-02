<?php

declare(strict_types=1);

namespace App\Filament\Resources\CourseResource\Pages;

use App\Filament\Resources\CourseResource;
use Filament\Resources\Pages\ViewRecord;

final class ViewCourse extends ViewRecord
{
    protected static string $resource = CourseResource::class;
}

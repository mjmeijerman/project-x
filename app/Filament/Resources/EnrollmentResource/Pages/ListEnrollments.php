<?php

declare(strict_types=1);

namespace App\Filament\Resources\EnrollmentResource\Pages;

use App\Filament\Resources\EnrollmentResource;
use Filament\Resources\Pages\ListRecords;

final class ListEnrollments extends ListRecords
{
    protected static string $resource = EnrollmentResource::class;

    /**
     * The sentence that keeps this list and the other one from reading as duplicates:
     * on the page, where the admin is standing, not in a manual.
     */
    public function getSubheading(): ?string
    {
        return __('panel.enrollments.help');
    }
}

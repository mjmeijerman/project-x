<?php

declare(strict_types=1);

namespace App\Filament\Resources\TraineeResource\Pages;

use App\Filament\Resources\TraineeResource;
use Filament\Resources\Pages\ListRecords;

final class ListTrainees extends ListRecords
{
    protected static string $resource = TraineeResource::class;

    /**
     * The sentence that keeps this list and the other one from reading as duplicates:
     * on the page, where the admin is standing, not in a manual.
     */
    public function getSubheading(): ?string
    {
        return __('panel.trainees.help');
    }
}

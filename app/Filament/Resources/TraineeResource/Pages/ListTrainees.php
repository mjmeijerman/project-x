<?php

declare(strict_types=1);

namespace App\Filament\Resources\TraineeResource\Pages;

use App\Filament\Resources\TraineeResource;
use Filament\Resources\Pages\ListRecords;

final class ListTrainees extends ListRecords
{
    protected static string $resource = TraineeResource::class;
}

<?php

declare(strict_types=1);

namespace App\Filament\Resources\OutboxMessageResource\Pages;

use App\Filament\Resources\OutboxMessageResource;
use Filament\Resources\Pages\ListRecords;

final class ListOutboxMessages extends ListRecords
{
    protected static string $resource = OutboxMessageResource::class;
}

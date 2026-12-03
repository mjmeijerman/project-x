<?php

declare(strict_types=1);

namespace App\Filament\Resources\AdminResource\Pages;

use App\Filament\Resources\AdminResource;
use Filament\Resources\Pages\ListRecords;

final class ListAdmins extends ListRecords
{
    protected static string $resource = AdminResource::class;
}

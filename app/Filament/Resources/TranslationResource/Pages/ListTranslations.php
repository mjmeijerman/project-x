<?php

declare(strict_types=1);

namespace App\Filament\Resources\TranslationResource\Pages;

use App\Filament\Resources\TranslationResource;
use Filament\Resources\Pages\ListRecords;

final class ListTranslations extends ListRecords
{
    protected static string $resource = TranslationResource::class;
}

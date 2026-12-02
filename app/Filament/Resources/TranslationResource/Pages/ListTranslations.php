<?php

declare(strict_types=1);

namespace App\Filament\Resources\TranslationResource\Pages;

use App\Filament\Resources\TranslationResource;
use Credentia\Shared\Infrastructure\Translation\TranslationIndex;
use Filament\Resources\Pages\ListRecords;

final class ListTranslations extends ListRecords
{
    protected static string $resource = TranslationResource::class;

    public function mount(): void
    {
        // Every shipped key gets a row before the table is built. Not a sync step the
        // admin has to know about: the lang files are the source of truth, and the page
        // is the form that edits them.
        app(TranslationIndex::class)->ensure();
    }
}

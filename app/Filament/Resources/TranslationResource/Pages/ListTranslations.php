<?php

declare(strict_types=1);

namespace App\Filament\Resources\TranslationResource\Pages;

use App\Filament\Concerns\GuardedByFeature;
use App\Filament\Resources\TranslationResource;
use Filament\Resources\Pages\ListRecords;
use Vakproef\Shared\Application\Feature\EnabledFeatures;
use Vakproef\Shared\Domain\Feature\Feature;
use Vakproef\Shared\Infrastructure\Translation\TranslationIndex;

final class ListTranslations extends ListRecords
{
    use GuardedByFeature;

    protected static string $resource = TranslationResource::class;

    public static function shouldRegisterNavigation(array $parameters = []): bool
    {
        return app(EnabledFeatures::class)->isEnabled(Feature::Translations);
    }

    public function mount(): void
    {
        // Every shipped key gets a row before the table is built. Not a sync step the
        // admin has to know about: the lang files are the source of truth, and the page
        // is the form that edits them.
        app(TranslationIndex::class)->ensure();
    }

    protected static function feature(): Feature
    {
        return Feature::Translations;
    }
}

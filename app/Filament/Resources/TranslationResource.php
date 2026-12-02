<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\Resources\TranslationResource\Pages\ListTranslations;
use Credentia\Shared\Application\Translation\ShippedTranslations;
use Credentia\Shared\Domain\Translation\Locale;
use Credentia\Shared\Domain\Translation\TranslationKey;
use Credentia\Shared\Infrastructure\Translation\TranslationOverrideWriter;
use Credentia\Shared\Infrastructure\Translation\TranslationRecord;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Translation overrides: list the keys the files ship, edit the value.
 *
 * There is no create page and no delete: the lang files decide which keys exist
 * (ADR-0005), so the resource lists what the files contain and the writer refuses a
 * key that is not shipped. Clearing the field removes the override.
 */
final class TranslationResource extends Resource
{
    protected static ?string $model = TranslationRecord::class;

    protected static ?string $slug = 'translations';

    public static function getModelLabel(): string
    {
        return 'Vertaling';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Vertalingen';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('locale')->label('Locale')->sortable()->badge(),
                TextColumn::make('key')->label('Key')->searchable()->sortable(),
                TextColumn::make('shipped')
                    ->label('In het bestand')
                    ->state(fn (TranslationRecord $record): string => app(ShippedTranslations::class)->forLocale(Locale::fromString($record->locale))[$record->key] ?? '')
                    ->wrap(),
                TextColumn::make('value')
                    ->label('Override')
                    ->state(fn (TranslationRecord $record): string => (string) $record->value)
                    ->placeholder('-')
                    ->wrap(),
            ])
            ->recordActions([
                Action::make('override')
                    ->label('Override')
                    ->schema([
                        Textarea::make('value')
                            ->label('Override (leeg = geen override)')
                            ->rows(2)
                            ->maxLength(1000),
                    ])
                    ->fillForm(fn (TranslationRecord $record): array => ['value' => $record->value])
                    ->action(function (TranslationRecord $record, array $data): void {
                        app(TranslationOverrideWriter::class)->set(
                            Locale::fromString($record->locale),
                            TranslationKey::fromString($record->key),
                            is_string($data['value'] ?? null) ? $data['value'] : null,
                        );
                    }),
            ]);
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListTranslations::route('/'),
        ];
    }
}

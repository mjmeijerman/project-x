<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\Resources\TranslationResource\Pages\ListTranslations;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Vakproef\Shared\Application\Feature\EnabledFeatures;
use Vakproef\Shared\Application\Translation\ShippedTranslations;
use Vakproef\Shared\Domain\Feature\Feature;
use Vakproef\Shared\Domain\Translation\Locale;
use Vakproef\Shared\Domain\Translation\TranslationKey;
use Vakproef\Shared\Infrastructure\Translation\TranslationOverrideWriter;
use Vakproef\Shared\Infrastructure\Translation\TranslationRecord;

/**
 * Translation overrides: list the keys the files ship, edit the value.
 *
 * There is no create page and no delete: the lang files decide which keys exist
 * (ADR-0005), so the resource lists what the files contain and the writer refuses a
 * key that is not shipped. Clearing the field removes the override.
 *
 * The list page fills any missing rows before it renders (TranslationIndex), so an
 * admin sees every shipped key without running `vakproef:translations:sync` first.
 * Search reaches the shipped value as well as the key: the value lives in a PHP file,
 * not in a column, so the term is mapped to the keys whose file value matches and the
 * query asks for those.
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

    public static function shouldRegisterNavigation(): bool
    {
        return app(EnabledFeatures::class)->isEnabled(Feature::Translations);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('locale')->label('Locale')->sortable()->badge(),
                TextColumn::make('key')
                    ->label('Key')
                    ->sortable()
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        /** @var Builder<TranslationRecord> $query */
                        return $query
                            ->whereLike('key', '%'.$search.'%')
                            ->orWhereIn('key', self::keysWhoseShippedValueMatches($search));
                    }),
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
            ->filters([
                SelectFilter::make('locale')
                    ->label('Locale')
                    ->options(array_combine(Locale::SHIPPED, Locale::SHIPPED)),
                // Only the rows an admin actually changed: the ones with a value.
                Filter::make('overridden')
                    ->label('Alleen overschreven')
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->whereNotNull('value')),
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

    /**
     * Keys whose *shipped* text contains the search term, in either locale.
     *
     * @return list<string>
     */
    private static function keysWhoseShippedValueMatches(string $search): array
    {
        $matches = [];
        $shipped = app(ShippedTranslations::class);

        foreach (Locale::SHIPPED as $locale) {
            foreach ($shipped->forLocale(Locale::fromString($locale)) as $key => $value) {
                if (stripos($value, $search) !== false) {
                    $matches[] = $key;
                }
            }
        }

        return array_values(array_unique($matches));
    }
}

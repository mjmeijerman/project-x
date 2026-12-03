<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Support\DomainRefusal;
use Filament\Actions\Action;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Feature\EnabledFeatures;
use Vakproef\Shared\Domain\Event\FeatureToggleRequested;
use Vakproef\Shared\Domain\Feature\Feature;
use Vakproef\Shared\Domain\Id;
use Vakproef\Shared\Infrastructure\Feature\FeatureRecord;

/**
 * The switches, one row per feature, each with its own save.
 *
 * A table and not a form: an admin changes one thing at a time and expects the rest of
 * the page to stay as it was. Each row says what the feature does and what a fresh
 * instance does with it, because "on" without "compared to what" is a question, not an
 * answer.
 *
 * Nothing is written here: the toggle is an Action that dispatches one intent event,
 * and the row changes when the command behind it has run. A page that saved its own
 * table would be the second write path this panel exists not to be.
 */
final class FeatureSettings extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationLabel = 'Features';

    protected static ?string $title = 'Features';

    protected static ?string $slug = 'features';

    protected string $view = 'filament.pages.feature-settings';

    public function mount(): void
    {
        // A row per feature before the table is built, the way the translation list
        // ensures its rows: the enum is the source of truth, and a page that starts
        // empty is a page an admin cannot use. The row's value is the current answer,
        // so the first save writes a decision and never a default.
        $states = app(EnabledFeatures::class)->all();

        foreach (Feature::all() as $feature) {
            FeatureRecord::query()->firstOrCreate(
                ['key' => $feature->value],
                ['enabled' => $states[$feature->value] ?? $feature->isEnabledByDefault()],
            );
        }
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(FeatureRecord::query()->orderBy('key'))
            ->searchable(false)
            ->columns([
                TextColumn::make('key')
                    ->label(__('panel.features.name'))
                    ->formatStateUsing(fn (string $state): string => __(Feature::from($state)->label()))
                    ->searchable(),
                TextColumn::make('key')
                    ->label(__('panel.features.description'))
                    ->formatStateUsing(fn (string $state): string => __(Feature::from($state)->description()))
                    ->wrap(),
                TextColumn::make('enabled')
                    ->label(__('panel.features.state'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('panel.features.on') : __('panel.features.off'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
                TextColumn::make('key')
                    ->label(__('panel.features.default'))
                    ->formatStateUsing(fn (string $state): string => Feature::from($state)->isEnabledByDefault()
                        ? __('panel.features.default_on')
                        : __('panel.features.default_off')),
            ])
            ->recordActions([
                Action::make('toggle')
                    ->label(__('panel.features.toggle'))
                    ->modalHeading(fn (FeatureRecord $record): string => __(Feature::from($record->key)->label()))
                    ->schema([
                        Toggle::make('enabled')
                            ->label(__('panel.features.state'))
                            ->default(fn (FeatureRecord $record): bool => (bool) $record->enabled),
                    ])
                    ->action(fn (FeatureRecord $record, array $data) => DomainRefusal::guard(fn () => app(EventDispatcher::class)->dispatch(new FeatureToggleRequested(
                        Id::generate(),
                        new \DateTimeImmutable('now'),
                        Feature::from($record->key),
                        (bool) $data['enabled'],
                    )))),
            ]);
    }
}

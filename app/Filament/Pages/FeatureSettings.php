<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Support\DomainRefusal;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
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
 *
 * What the switch controls is not only its own row: a feature that goes off takes its
 * navigation entry with it, and that entry is drawn by the sidebar. The toggle answers
 * by asking the chrome to re-render, so the effect is on screen in the same round trip.
 */
final class FeatureSettings extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'features';

    protected string $view = 'filament.pages.feature-settings';

    public static function getNavigationLabel(): string
    {
        return __('panel.features.navigation');
    }

    public function getTitle(): string
    {
        return __('panel.features.title');
    }

    public function getBreadcrumb(): string
    {
        return __('panel.features.title');
    }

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
                // Four columns, and four different attributes behind them: Filament keys
                // both the component and its cached state by attribute, so three columns
                // reading `key` rendered one column's cell three times.
                TextColumn::make('name')
                    ->label(__('panel.features.name'))
                    ->state(fn (FeatureRecord $record): string => __(Feature::from($record->key)->label())),
                TextColumn::make('description')
                    ->label(__('panel.features.description'))
                    ->state(fn (FeatureRecord $record): string => __(Feature::from($record->key)->description()))
                    ->wrap(),
                ToggleColumn::make('enabled')
                    ->label(__('panel.features.state'))
                    // One click, one intent event, and the switch shows what the database
                    // says afterwards: the page never writes the row itself (ADR-0003).
                    // Filament saves the record itself when no callback is given, so this
                    // callback is also what keeps the panel out of the write path.
                    ->updateStateUsing(function (FeatureRecord $record, bool $state): bool {
                        DomainRefusal::guard(fn () => app(EventDispatcher::class)->dispatch(new FeatureToggleRequested(
                            Id::generate(),
                            new \DateTimeImmutable('now'),
                            Feature::from($record->key),
                            $state,
                        )));

                        // "bij toggles als je een toggle uit zet moet het ook gelijk
                        // verdwijnen zonder refresh": the entry the switch controls lives
                        // in the panel's chrome, which is two Livewire components of its
                        // own and is built from this same state. Ask both to re-render in
                        // this round trip - the state is already written, so what comes
                        // back is the sidebar without the entry, before anyone could have
                        // pressed F5. A redirect would also work and would be a page load
                        // to show a row disappearing.
                        $this->dispatch('refresh-sidebar');
                        $this->dispatch('refresh-topbar');

                        return (bool) FeatureRecord::query()->whereKey($record->getKey())->value('enabled');
                    }),
                TextColumn::make('default')
                    ->label(__('panel.features.default'))
                    ->state(fn (FeatureRecord $record): string => Feature::from($record->key)->isEnabledByDefault()
                        ? __('panel.features.default_on')
                        : __('panel.features.default_off')),
            ]);
    }
}

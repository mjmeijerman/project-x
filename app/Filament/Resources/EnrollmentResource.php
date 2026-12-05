<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\Resources\EnrollmentResource\Pages\ListEnrollments;
use App\Filament\Resources\EnrollmentResource\Pages\ViewEnrollment;
use App\Filament\Support\PanelRows;
use App\Support\PanelDate;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Vakproef\Enrollment\Infrastructure\Persistence\EnrollmentRecord;

/**
 * Enrollments: who is on which course, and how far they got.
 *
 * Read-only except for one decision - withdrawing a seat - because a learner's progress
 * is written by the event chain and by nobody else (ADR-0003). The panel says who and
 * which in words: a deelnemer by name and email, a cursus by title, a state in the panel's
 * language. The two ids stay reachable on the detail page, where they are labelled as ids
 * and carry a copy button, because a support desk asks for them and a row's identity is
 * never a uuid.
 *
 * The list answers one question, and the page's own sentence says which one: it is not
 * the trainee list with progress bolted on. That page answers "who has access".
 */
final class EnrollmentResource extends Resource
{
    protected static ?string $model = EnrollmentRecord::class;

    protected static ?string $slug = 'enrollments';

    public static function getModelLabel(): string
    {
        return __('enrollment.title');
    }

    public static function getPluralModelLabel(): string
    {
        return __('enrollment.title');
    }

    public static function table(Table $table): Table
    {
        $rows = app(PanelRows::class);

        return $table
            ->defaultSort('enrolled_at', 'desc')
            ->columns([
                TextColumn::make('learner_name')
                    ->label(__('panel.table.learner'))
                    ->description(fn (EnrollmentRecord $record): string => $rows->traineeEmail((string) $record->learner_id) ?? '')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('course_id')
                    ->label(__('panel.table.course'))
                    ->state(fn (EnrollmentRecord $record): string => $rows->course((string) $record->course_id) ?? __('enrollment.course_fallback'))
                    ->wrap(),
                TextColumn::make('status')
                    ->label(__('panel.table.status'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => $rows->status($state))
                    ->color(fn (EnrollmentRecord $record): string => $rows->enrollmentColour($record)),
                TextColumn::make('enrolled_at')
                    ->label(__('panel.table.enrolled_at'))
                    ->dateTime(PanelDate::dateTime()),
                TextColumn::make('completed_at')
                    ->label(__('panel.table.completed_at'))
                    ->dateTime(PanelDate::dateTime())
                    ->placeholder('-'),
            ])
            ->recordActions([
                // One glyph, named twice from one string: `Bekijken` is the tooltip a
                // pointer reads and the name a screen reader announces.
                ViewAction::make()
                    ->label(__('panel.action.view'))
                    ->icon('heroicon-o-eye')
                    ->iconButton(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $rows = app(PanelRows::class);

        return $schema->components([
            Section::make(__('enrollment.title'))
                ->columns(2)
                ->schema([
                    TextEntry::make('learner_name')
                        ->label(__('panel.table.learner'))
                        ->placeholder(__('enrollment.course_fallback'))
                        ->helperText(fn (EnrollmentRecord $record): string => $rows->traineeEmail((string) $record->learner_id) ?? '')
                        ->url(fn (EnrollmentRecord $record): ?string => $rows->traineeUrl((string) $record->learner_id)),
                    TextEntry::make('course_id')
                        ->label(__('panel.table.course'))
                        ->state(fn (EnrollmentRecord $record): string => $rows->course((string) $record->course_id) ?? __('enrollment.course_fallback'))
                        ->url(fn (EnrollmentRecord $record): ?string => $rows->courseUrl((string) $record->course_id)),
                    TextEntry::make('status')
                        ->label(__('panel.table.status'))
                        ->badge()
                        ->formatStateUsing(fn (?string $state): string => $rows->status($state))
                        ->color(fn (EnrollmentRecord $record): string => $rows->enrollmentColour($record)),
                    TextEntry::make('enrolled_at')
                        ->label(__('panel.table.enrolled_at'))
                        ->dateTime(PanelDate::dateTime()),
                    TextEntry::make('completed_at')
                        ->label(__('panel.table.completed_at'))
                        ->dateTime(PanelDate::dateTime())
                        ->placeholder('-'),
                ]),
            // Last, and labelled: an id a person can copy for support, never a row's name.
            Section::make(__('panel.record.technical'))
                ->collapsed()
                ->schema([
                    TextEntry::make('id')
                        ->label(__('panel.record.id'))
                        ->helperText(__('panel.record.id_help'))
                        ->fontFamily('mono')
                        ->copyable()
                        ->copyMessage(__('panel.record.id_copied')),
                ]),
        ]);
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListEnrollments::route('/'),
            'view' => ViewEnrollment::route('/{record}'),
        ];
    }
}

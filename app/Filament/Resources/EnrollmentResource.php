<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\Resources\EnrollmentResource\Pages\ListEnrollments;
use App\Filament\Resources\EnrollmentResource\Pages\ViewEnrollment;
use Credentia\Enrollment\Infrastructure\Persistence\EnrollmentRecord;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Enrollments: list and view, nothing else.
 *
 * A learner's progress is written by the event chain and by nobody else, so the
 * panel has no edit surface here at all (ADR-0003). A read-only screen is the
 * honest shape, not a missing feature.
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
        return $table
            ->defaultSort('enrolled_at', 'desc')
            ->columns([
                TextColumn::make('learner_id')->label('Learner')->searchable(),
                TextColumn::make('course_id')->label('Course')->searchable(),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('enrolled_at')->label('Enrolled')->dateTime(),
                TextColumn::make('completed_at')->label(__('enrollment.completed.title'))->dateTime()->placeholder('-'),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('id')->label('Id'),
            TextEntry::make('learner_id')->label('Learner'),
            TextEntry::make('course_id')->label('Course'),
            TextEntry::make('status')->label('Status'),
            TextEntry::make('enrolled_at')->label('Enrolled'),
            TextEntry::make('completed_at')->label(__('enrollment.completed.title'))->placeholder('-'),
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

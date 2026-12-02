<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\Resources\CourseResource\Pages\ListCourses;
use App\Filament\Resources\CourseResource\Pages\ViewCourse;
use Credentia\Catalog\Domain\Event\CourseArchivalRequested;
use Credentia\Catalog\Domain\Event\CourseCreationRequested;
use Credentia\Catalog\Domain\Event\CoursePublicationRequested;
use Credentia\Catalog\Domain\Event\LessonAdditionRequested;
use Credentia\Catalog\Infrastructure\Persistence\CourseRecord;
use Credentia\Shared\Application\EventDispatcher;
use Credentia\Shared\Domain\Id;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Courses: list, view, and the four writes an admin may cause.
 *
 * Every write is an intent event, never a save: the panel is one more caller of the
 * write path the API already uses (ADR-0003), and the chain behind it is the same.
 */
final class CourseResource extends Resource
{
    protected static ?string $model = CourseRecord::class;

    protected static ?string $slug = 'courses';

    protected static ?string $recordTitleAttribute = 'title';

    public static function getModelLabel(): string
    {
        return __('catalog.title');
    }

    public static function getPluralModelLabel(): string
    {
        return __('catalog.title');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('code')
                    ->label('Code')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('title')
                    ->label('Titel')
                    ->searchable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge(),
                TextColumn::make('published_at')
                    ->label(__('catalog.published'))
                    ->dateTime()
                    ->placeholder('-'),
                TextColumn::make('archived_at')
                    ->label(__('catalog.archived'))
                    ->dateTime()
                    ->placeholder('-'),
            ])
            ->headerActions([
                Action::make('create')
                    ->label(__('catalog.title').' +')
                    ->schema([
                        TextInput::make('code')->required()->maxLength(32),
                        TextInput::make('title')->required()->maxLength(255),
                    ])
                    ->action(function (array $data): void {
                        app(EventDispatcher::class)->dispatch(new CourseCreationRequested(
                            Id::generate(),
                            new \DateTimeImmutable('now'),
                            Id::generate(),
                            (string) $data['code'],
                            (string) $data['title'],
                        ));
                    }),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('publish')
                    ->label(__('catalog.published'))
                    ->requiresConfirmation()
                    ->visible(fn (CourseRecord $record): bool => $record->status === 'draft')
                    ->action(fn (CourseRecord $record) => app(EventDispatcher::class)->dispatch(new CoursePublicationRequested(
                        Id::generate(),
                        new \DateTimeImmutable('now'),
                        Id::fromString($record->id),
                    ))),
                Action::make('archive')
                    ->label(__('catalog.archived'))
                    ->requiresConfirmation()
                    ->visible(fn (CourseRecord $record): bool => $record->status !== 'archived')
                    ->action(fn (CourseRecord $record) => app(EventDispatcher::class)->dispatch(new CourseArchivalRequested(
                        Id::generate(),
                        new \DateTimeImmutable('now'),
                        Id::fromString($record->id),
                    ))),
                Action::make('addLesson')
                    ->label('Les toevoegen')
                    ->schema([
                        TextInput::make('title')->required()->maxLength(255),
                    ])
                    ->action(fn (CourseRecord $record, array $data) => app(EventDispatcher::class)->dispatch(new LessonAdditionRequested(
                        Id::generate(),
                        new \DateTimeImmutable('now'),
                        Id::fromString($record->id),
                        Id::generate(),
                        (string) $data['title'],
                    ))),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListCourses::route('/'),
            'view' => ViewCourse::route('/{record}'),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\Resources\OutboxMessageResource\Pages\ListOutboxMessages;
use Credentia\Enrollment\Domain\Event\OutboxRetryRequested;
use Credentia\Enrollment\Infrastructure\Persistence\OutboxMessageRecord;
use Credentia\Shared\Application\EventDispatcher;
use Credentia\Shared\Domain\Id;
use Filament\Actions\Action;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * The outbox: what is waiting, what failed, and a way to try again.
 *
 * Retrying is itself an intent event, so the retry is a reviewable step in the same
 * chain as everything else and shows up in the log with a correlation id.
 */
final class OutboxMessageResource extends Resource
{
    protected static ?string $model = OutboxMessageRecord::class;

    protected static ?string $slug = 'outbox';

    public static function getModelLabel(): string
    {
        return 'Outbox';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Outbox';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('occurred_at', 'desc')
            ->columns([
                TextColumn::make('event_name')->label('Event')->searchable(),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('attempts')->label('Attempts'),
                TextColumn::make('occurred_at')->label('Occurred')->dateTime(),
                TextColumn::make('last_error')->label('Last error')->limit(60)->placeholder('-'),
            ])
            ->recordActions([
                Action::make('retry')
                    ->label('Retry')
                    ->requiresConfirmation()
                    ->visible(fn (OutboxMessageRecord $record): bool => $record->status !== OutboxMessageRecord::DISPATCHED)
                    ->action(fn (OutboxMessageRecord $record) => app(EventDispatcher::class)->dispatch(new OutboxRetryRequested(
                        Id::generate(),
                        new \DateTimeImmutable('now'),
                        Id::fromString($record->event_id),
                    ))),
            ]);
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListOutboxMessages::route('/'),
        ];
    }
}

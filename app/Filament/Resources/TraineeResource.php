<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\Resources\TraineeResource\Pages\ListTrainees;
use App\Filament\Resources\TraineeResource\Pages\ViewTrainee;
use App\Filament\Support\DomainRefusal;
use App\Filament\Support\PanelRows;
use App\Support\PanelDate;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Vakproef\Enrollment\Domain\Event\EnrollmentCancellationRequested;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Account\AccountRemoval;
use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Domain\Event\InvitationResendRequested;
use Vakproef\Trainee\Domain\Event\TraineeRemovalRequested;
use Vakproef\Trainee\Domain\Event\TraineeTwoFactorClearRequested;
use Vakproef\Trainee\Infrastructure\Persistence\TraineeRecord;

/**
 * Trainees: who was invited, whether they came, and the two decisions an admin takes
 * about them - send the link again, or take the course away.
 *
 * Both are intent events; the panel never writes a row. Resending is the same event
 * the invitation page dispatches when a link has expired, so there is one path to a
 * token and one place where an old link stops working.
 */
final class TraineeResource extends Resource
{
    protected static ?string $model = TraineeRecord::class;

    protected static ?string $slug = 'trainees';

    public static function getModelLabel(): string
    {
        return __('trainee.title');
    }

    public static function getPluralModelLabel(): string
    {
        return __('trainee.title');
    }

    /**
     * A revoked or removed account is not in this list, so it is not in the impersonation
     * picker either: the action lives on a row that no longer appears.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereNull('revoked_at')->whereNull('deleted_at');
    }

    public static function table(Table $table): Table
    {
        $rows = app(PanelRows::class);

        return $table
            ->defaultSort('invited_at', 'desc')
            ->columns([
                TextColumn::make('name')->label(__('panel.table.name'))->searchable(),
                TextColumn::make('email')->label(__('panel.table.email'))->searchable(),
                TextColumn::make('status')
                    ->label(__('panel.table.status'))
                    ->badge()
                    ->formatStateUsing(fn (mixed $state): string => $rows->status(is_string($state) ? $state : null)),
                TextColumn::make('two_factor_method')
                    ->label(__('two_factor.panel.section'))
                    ->badge()
                    ->formatStateUsing(fn (mixed $state): string => match ($state) {
                        'app' => __('two_factor.panel.method_app'),
                        'email' => __('two_factor.panel.method_email'),
                        default => __('two_factor.panel.not_enrolled'),
                    }),
                // The course by title, not by the uuid that names it in the row.
                TextColumn::make('course_id')
                    ->label(__('panel.table.course'))
                    ->state(fn (TraineeRecord $record): string => $rows->course($record->course_id) ?? '-'),
                TextColumn::make('invited_at')->label(__('panel.table.invited_at'))->dateTime(PanelDate::dateTime()),
                TextColumn::make('activated_at')->label(__('panel.table.activated_at'))->dateTime(PanelDate::dateTime())->placeholder('-'),
            ])
            ->recordActions([
                ViewAction::make()
                    ->label(__('panel.action.view'))
                    ->icon('heroicon-o-eye')
                    ->iconButton(),
                // A learner who lost their phone calls the school; this is what the desk
                // presses. Their factor is cleared and the next sign-in enrols again.
                Action::make('clearTwoFactor')
                    ->label(__('two_factor.panel.clear'))
                    ->icon('heroicon-o-shield-exclamation')
                    ->iconButton()
                    ->color('warning')
                    ->visible(fn (TraineeRecord $record): bool => $record->two_factor_method !== null)
                    ->requiresConfirmation()
                    ->modalHeading(__('two_factor.panel.clear'))
                    ->modalDescription(__('two_factor.panel.clear_help'))
                    ->modalSubmitActionLabel(__('two_factor.panel.clear'))
                    ->action(fn (TraineeRecord $record) => DomainRefusal::guard(fn () => app(EventDispatcher::class)->dispatch(new TraineeTwoFactorClearRequested(
                        Id::generate(),
                        new \DateTimeImmutable('now'),
                        (string) $record->getKey(),
                        (string) auth('admin')->id(),
                        'admin_cleared',
                    ))))
                    ->successNotificationTitle(__('two_factor.panel.clear_success')),
                Action::make('resend')
                    ->label(__('panel.action.resend_invitation'))
                    ->icon('heroicon-o-paper-airplane')
                    ->iconButton()
                    ->requiresConfirmation()
                    ->modalHeading(__('panel.action.resend_invitation'))
                    ->modalSubmitActionLabel(__('panel.action.resend_invitation'))
                    // An account that is already in use gets no second link; the command
                    // refuses it quietly, and hiding the action says so before the click.
                    ->visible(fn (TraineeRecord $record): bool => $record->status === 'invited')
                    ->action(fn (TraineeRecord $record) => app(EventDispatcher::class)->dispatch(new InvitationResendRequested(
                        Id::generate(),
                        new \DateTimeImmutable('now'),
                        (string) $record->email,
                    ))),
                // Inloggen als: a POST, never a link someone could prefetch, and the
                // session work stays in the controller that owns it.
                Action::make('impersonate')
                    ->label(__('panel.trainees.impersonate'))
                    ->icon('heroicon-o-user')
                    ->iconButton()
                    ->requiresConfirmation()
                    ->modalHeading(__('panel.trainees.impersonate_heading'))
                    ->modalDescription(__('panel.trainees.impersonate_explain'))
                    ->modalSubmitActionLabel(__('panel.trainees.impersonate'))
                    ->action(fn (TraineeRecord $record) => redirect()->route('admin.impersonate.start', ['trainee' => (string) $record->getKey()])),
                Action::make('revoke')
                    ->label(__('panel.seat.withdraw'))
                    ->icon('heroicon-o-user-minus')
                    ->iconButton()
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(__('panel.seat.withdraw'))
                    ->modalDescription(__('panel.seat.withdraw_explain'))
                    ->modalSubmitActionLabel(__('panel.seat.withdraw'))
                    ->visible(fn (TraineeRecord $record): bool => $record->enrollment_id !== null)
                    ->action(fn (TraineeRecord $record) => app(EventDispatcher::class)->dispatch(new EnrollmentCancellationRequested(
                        Id::generate(),
                        new \DateTimeImmutable('now'),
                        Id::fromString((string) $record->enrollment_id),
                    ))),
                // Two verbs, and they are not degrees of the same one: revoking keeps the
                // account and every record that names it, deleting removes the person.
                // Both refuse out loud - a seat still held is a sentence naming the
                // course, never a hidden button.
                Action::make('revokeAccess')
                    ->label(__('panel.accounts.revoke'))
                    ->icon('heroicon-o-no-symbol')
                    ->iconButton()
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading(__('panel.accounts.revoke'))
                    ->modalDescription(__('panel.accounts.revoke_explain'))
                    ->modalSubmitActionLabel(__('panel.accounts.revoke'))
                    ->action(fn (TraineeRecord $record) => DomainRefusal::guard(fn () => app(EventDispatcher::class)->dispatch(new TraineeRemovalRequested(
                        Id::generate(),
                        new \DateTimeImmutable('now'),
                        Id::fromString((string) $record->getKey()),
                        AccountRemoval::Revoke,
                        '',
                    ))))
                    ->successNotificationTitle(__('panel.accounts.revoked')),
                Action::make('deleteAccount')
                    ->label(__('panel.accounts.delete'))
                    ->icon('heroicon-o-trash')
                    ->iconButton()
                    ->color('danger')
                    ->schema([
                        TextInput::make('confirmation')
                            ->label(__('panel.accounts.confirm_label'))
                            ->helperText(fn (TraineeRecord $record): string => __('panel.accounts.confirm_help', ['email' => (string) $record->email]))
                            ->required(),
                    ])
                    ->modalHeading(__('panel.accounts.delete'))
                    ->modalDescription(__('panel.accounts.delete_explain'))
                    ->modalSubmitActionLabel(__('panel.accounts.delete'))
                    ->action(fn (TraineeRecord $record, array $data) => DomainRefusal::guard(fn () => app(EventDispatcher::class)->dispatch(new TraineeRemovalRequested(
                        Id::generate(),
                        new \DateTimeImmutable('now'),
                        Id::fromString((string) $record->getKey()),
                        AccountRemoval::Delete,
                        (string) $data['confirmation'],
                    ))))
                    ->successNotificationTitle(__('panel.accounts.deleted')),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $rows = app(PanelRows::class);

        return $schema->components([
            Section::make(__('trainee.title'))
                ->columns(2)
                ->schema([
                    TextEntry::make('name')->label(__('panel.table.name')),
                    TextEntry::make('email')->label(__('panel.table.email')),
                    TextEntry::make('status')
                        ->label(__('panel.table.status'))
                        ->badge()
                        ->formatStateUsing(fn (mixed $state): string => $rows->status(is_string($state) ? $state : null)),
                    TextEntry::make('two_factor_method')
                        ->label(__('two_factor.panel.section'))
                        ->formatStateUsing(fn (mixed $state): string => match ($state) {
                            'app' => __('two_factor.panel.method_app'),
                            'email' => __('two_factor.panel.method_email'),
                            default => __('two_factor.panel.not_enrolled'),
                        }),
                    TextEntry::make('course_id')
                        ->label(__('panel.table.course'))
                        ->state(fn (TraineeRecord $record): string => $rows->course($record->course_id) ?? '-')
                        ->url(fn (TraineeRecord $record): ?string => $rows->courseUrl($record->course_id)),
                    // A link with words, not the link's own address: the row said
                    // "Inschrijving" over a uuid, which is neither the course nor a way in.
                    TextEntry::make('enrollment_id')
                        ->label(__('panel.table.enrollment'))
                        ->formatStateUsing(fn (): string => __('panel.action.open_enrollment'))
                        ->placeholder('-')
                        ->url(fn (TraineeRecord $record): ?string => $rows->enrollmentUrl($record->enrollment_id)),
                    TextEntry::make('invited_at')->label(__('panel.table.invited_at'))->dateTime(PanelDate::dateTime()),
                    TextEntry::make('invitation_expires_at')->label(__('panel.table.invitation_expires'))->dateTime(PanelDate::dateTime()),
                    TextEntry::make('activated_at')->label(__('panel.table.activated_at'))->dateTime(PanelDate::dateTime())->placeholder('-'),
                ]),
            // Last, and labelled: the id a support desk asks for, not a row's identity.
            Section::make(__('panel.record.technical'))
                ->collapsed()
                ->schema([
                    TextEntry::make('id')
                        ->label(__('panel.record.id'))
                        ->helperText(__('panel.record.id_help'))
                        ->fontFamily('mono')
                        ->copyable()
                        ->copyMessage(__('panel.record.id_copied')),
                    TextEntry::make('enrollment_id')
                        ->label(__('panel.record.enrollment_id'))
                        ->fontFamily('mono')
                        ->placeholder('-')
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
            'index' => ListTrainees::route('/'),
            'view' => ViewTrainee::route('/{record}'),
        ];
    }
}

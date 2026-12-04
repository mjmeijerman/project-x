<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\Resources\TraineeResource\Pages\ListTrainees;
use App\Filament\Resources\TraineeResource\Pages\ViewTrainee;
use App\Filament\Support\DomainRefusal;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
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
        return $table
            ->defaultSort('invited_at', 'desc')
            ->columns([
                TextColumn::make('name')->label(__('trainee.shell.greeting'))->searchable(),
                TextColumn::make('email')->label(__('trainee.login.email'))->searchable(),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('two_factor_method')
                    ->label(__('two_factor.panel.section'))
                    ->badge()
                    ->formatStateUsing(fn (mixed $state): string => match ($state) {
                        'app' => __('two_factor.panel.method_app'),
                        'email' => __('two_factor.panel.method_email'),
                        default => __('two_factor.panel.not_enrolled'),
                    }),
                TextColumn::make('course_id')->label(__('trainee.certificates.course'))->searchable()->placeholder('-'),
                TextColumn::make('invited_at')->label(__('trainee.invitation.title'))->dateTime(),
                TextColumn::make('activated_at')->label(__('trainee.invitation.chosen'))->dateTime()->placeholder('-'),
            ])
            ->recordActions([
                ViewAction::make(),
                // A learner who lost their phone calls the school; this is what the desk
                // presses. Their factor is cleared and the next sign-in enrols again.
                Action::make('clearTwoFactor')
                    ->label(__('two_factor.panel.clear'))
                    ->icon('heroicon-o-shield-exclamation')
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
                    ->label(__('trainee.invitation.resend'))
                    ->requiresConfirmation()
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
                    ->requiresConfirmation()
                    ->modalHeading(__('panel.trainees.impersonate_heading'))
                    ->modalDescription(__('panel.trainees.impersonate_explain'))
                    ->modalSubmitActionLabel(__('panel.trainees.impersonate'))
                    ->action(fn (TraineeRecord $record) => redirect()->route('admin.impersonate.start', ['trainee' => (string) $record->getKey()])),
                Action::make('revoke')
                    ->label(__('trainee.courses.cancelled'))
                    ->color('danger')
                    ->requiresConfirmation()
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
        return $schema->components([
            TextEntry::make('id')->label('Id'),
            TextEntry::make('name')->label(__('trainee.shell.greeting')),
            TextEntry::make('email')->label(__('trainee.login.email')),
            TextEntry::make('status')->label('Status'),
            TextEntry::make('course_id')->label(__('trainee.certificates.course'))->placeholder('-'),
            TextEntry::make('enrollment_id')->label('Enrollment')->placeholder('-'),
            TextEntry::make('invited_at')->label(__('trainee.invitation.title')),
            TextEntry::make('invitation_expires_at')->label(__('trainee.invitation.expires')),
            TextEntry::make('activated_at')->label(__('trainee.invitation.chosen'))->placeholder('-'),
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

<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\Resources\AdminResource\Pages\ListAdmins;
use App\Filament\Support\DomainRefusal;
use App\Models\AdminUser;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Account\AccountRemoval;
use Vakproef\Shared\Domain\Event\AdminInvitationRequested;
use Vakproef\Shared\Domain\Event\AdminRemovalRequested;
use Vakproef\Shared\Domain\Event\AdminTwoFactorClearRequested;
use Vakproef\Shared\Domain\Exception\CannotClearOwnTwoFactor;
use Vakproef\Shared\Domain\Id;

/**
 * The instance's admins, the action that adds one, and the two that take it away.
 *
 * There is no password field here on purpose: inviting a colleague mails them a link and
 * they choose their own. The artisan command still exists for the first account on a
 * fresh server, which is the only moment nobody is signed in to press this button.
 */
final class AdminResource extends Resource
{
    protected static ?string $model = AdminUser::class;

    protected static ?string $slug = 'beheerders';

    protected static ?string $recordTitleAttribute = 'email';

    public static function getModelLabel(): string
    {
        return __('admin.title');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.title');
    }

    /**
     * An account that lost its access is not in this list, and that is the whole of "it
     * leaves every picker": the panel has one query per resource.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereNull('revoked_at')->whereNull('deleted_at');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->label(__('admin.invite_name'))->searchable(),
                TextColumn::make('email')->label(__('admin.invite_email'))->searchable(),
                // Which factor, not whether: "not set up yet" is a normal state for a
                // freshly invited admin and the column has to say so without alarm.
                TextColumn::make('two_factor_method')
                    ->label(__('two_factor.panel.section'))
                    ->badge()
                    ->formatStateUsing(fn (mixed $state): string => match ($state) {
                        'app' => __('two_factor.panel.method_app'),
                        'email' => __('two_factor.panel.method_email'),
                        default => __('two_factor.panel.not_enrolled'),
                    }),
                TextColumn::make('created_at')->label(__('admin.since'))->dateTime()->sortable()->placeholder('-'),
            ])
            ->headerActions([
                Action::make('invite')
                    ->label(__('admin.invite'))
                    ->icon('heroicon-o-envelope')
                    ->schema([
                        TextInput::make('name')->label(__('admin.invite_name'))->required()->maxLength(120),
                        TextInput::make('email')->label(__('admin.invite_email'))->email()->required()->maxLength(191),
                    ])
                    ->action(fn (array $data) => DomainRefusal::guardOrHalt(fn () => app(EventDispatcher::class)->dispatch(new AdminInvitationRequested(
                        Id::generate(),
                        new \DateTimeImmutable('now'),
                        Id::generate()->toString(),
                        (string) $data['name'],
                        (string) $data['email'],
                    ))))
                    ->successNotificationTitle(__('admin.invite_sent')),
            ])
            ->recordActions([
                // "Lost my phone and my codes" ends here: an admin takes the factor away
                // and the account sets it up again at its next sign-in. Their own factor
                // is refused by the command, and the refusal is a sentence.
                Action::make('clearTwoFactor')
                    ->label(__('two_factor.panel.clear'))
                    ->icon('heroicon-o-shield-exclamation')
                    ->iconButton()
                    ->color('warning')
                    ->visible(fn (AdminUser $record): bool => $record->two_factor_method !== null)
                    ->requiresConfirmation()
                    ->modalHeading(__('two_factor.panel.clear'))
                    ->modalDescription(__('two_factor.panel.clear_help'))
                    ->modalSubmitActionLabel(__('two_factor.panel.clear'))
                    ->action(fn (AdminUser $record) => DomainRefusal::guardOrHalt(function () use ($record): void {
                        $actor = (string) auth('admin')->id();

                        if ((string) $record->getKey() === $actor) {
                            throw CannotClearOwnTwoFactor::create();
                        }

                        app(EventDispatcher::class)->dispatch(new AdminTwoFactorClearRequested(
                            Id::generate(),
                            new \DateTimeImmutable('now'),
                            (string) $record->getKey(),
                            $actor,
                            'admin_cleared',
                        ));
                    }))
                    ->successNotificationTitle(__('two_factor.panel.clear_success')),
                // Revoked, not removed: the row stays, the history stays, and the
                // account can do nothing. The command refuses the two cases the panel
                // should not decide (yourself, the last admin) with a sentence.
                Action::make('revokeAccess')
                    ->label(__('panel.accounts.revoke'))
                    ->icon('heroicon-o-no-symbol')
                    ->iconButton()
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading(__('panel.accounts.revoke'))
                    ->modalDescription(__('panel.accounts.revoke_explain'))
                    ->modalSubmitActionLabel(__('panel.accounts.revoke'))
                    ->action(fn (AdminUser $record) => DomainRefusal::guardOrHalt(fn () => app(EventDispatcher::class)->dispatch(new AdminRemovalRequested(
                        Id::generate(),
                        new \DateTimeImmutable('now'),
                        (string) $record->getKey(),
                        (string) auth('admin')->id(),
                        AccountRemoval::Revoke,
                        '',
                    ))))
                    ->successNotificationTitle(__('panel.accounts.revoked')),
                // Typing the address, not clicking twice: the action that ends a person's
                // account is the one that has to be hard to do by accident.
                Action::make('deleteAccount')
                    ->label(__('panel.accounts.delete'))
                    ->icon('heroicon-o-trash')
                    ->iconButton()
                    ->color('danger')
                    ->schema([
                        TextInput::make('confirmation')
                            ->label(__('panel.accounts.confirm_label'))
                            ->helperText(fn (AdminUser $record): string => __('panel.accounts.confirm_help', ['email' => (string) $record->email]))
                            ->required(),
                    ])
                    ->modalHeading(__('panel.accounts.delete'))
                    ->modalDescription(__('panel.accounts.delete_explain'))
                    ->modalSubmitActionLabel(__('panel.accounts.delete'))
                    ->action(fn (AdminUser $record, array $data) => DomainRefusal::guardOrHalt(fn () => app(EventDispatcher::class)->dispatch(new AdminRemovalRequested(
                        Id::generate(),
                        new \DateTimeImmutable('now'),
                        (string) $record->getKey(),
                        (string) auth('admin')->id(),
                        AccountRemoval::Delete,
                        (string) $data['confirmation'],
                    ))))
                    ->successNotificationTitle(__('panel.accounts.deleted')),
            ]);
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListAdmins::route('/'),
        ];
    }
}

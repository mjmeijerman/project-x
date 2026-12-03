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
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Event\AdminInvitationRequested;
use Vakproef\Shared\Domain\Id;

/**
 * The instance's admins, and the one action that adds one.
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

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->label(__('admin.invite_name'))->searchable(),
                TextColumn::make('email')->label(__('admin.invite_email'))->searchable(),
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
                    ->action(fn (array $data) => DomainRefusal::guard(fn () => app(EventDispatcher::class)->dispatch(new AdminInvitationRequested(
                        Id::generate(),
                        new \DateTimeImmutable('now'),
                        Id::generate()->toString(),
                        (string) $data['name'],
                        (string) $data['email'],
                    ))))
                    ->successNotificationTitle(__('admin.invite_sent')),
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

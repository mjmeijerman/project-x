<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\Resources\CertificateResource\Pages\ListCertificates;
use App\Filament\Resources\CertificateResource\Pages\ViewCertificate;
use App\Filament\Support\CertificateRules;
use App\Filament\Support\DomainRefusal;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Vakproef\Certification\Domain\Event\CertificateRevocationRequested;
use Vakproef\Certification\Infrastructure\Persistence\CertificateRecord;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Id;

/**
 * Certificates: list, view, and revoke.
 *
 * There is no create action and no edit action on purpose: a certificate is issued by
 * the event chain and by nothing else (ADR-0003). Revoking dispatches an intent event,
 * like every other write in this panel, and the reason is required because a withdrawal
 * nobody can explain later is indistinguishable from an accident.
 */
final class CertificateResource extends Resource
{
    protected static ?string $model = CertificateRecord::class;

    protected static ?string $slug = 'certificates';

    protected static ?string $recordTitleAttribute = 'number';

    public static function getModelLabel(): string
    {
        return __('certification.title');
    }

    public static function getPluralModelLabel(): string
    {
        return __('certification.title');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('issued_at', 'desc')
            ->columns([
                TextColumn::make('number')->label(__('certification.number'))->searchable()->sortable(),
                TextColumn::make('learner_name')->label(__('certification.holder'))->searchable(),
                TextColumn::make('course_title')->label(__('certification.course'))->placeholder('-'),
                TextColumn::make('issued_at')->label(__('certification.issued'))->dateTime()->sortable(),
                TextColumn::make('revoked_at')->label(__('certification.revoked'))->dateTime()->placeholder('-'),
            ])
            ->recordActions([
                // The page an employer is handed, in its own tab: the admin keeps the list
                // they were working in. Same url the trainee's own card links to.
                Action::make('open')
                    ->label(__('panel.action.open_certificate'))
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->iconButton()
                    ->url(fn (CertificateRecord $record): string => route('certificates.show', ['number' => $record->number]))
                    ->openUrlInNewTab(),
                ViewAction::make()
                    ->label(__('panel.action.view'))
                    ->icon('heroicon-o-eye')
                    ->iconButton(),
                Action::make('revoke')
                    ->label(__('certification.revoke'))
                    ->icon('heroicon-o-x-circle')
                    ->iconButton()
                    ->color('danger')
                    ->requiresConfirmation()
                    ->schema([
                        Textarea::make('reason')->label(__('certification.reason'))->required()->maxLength(255),
                    ])
                    ->visible(fn (CertificateRecord $record): bool => app(CertificateRules::class)->canBeRevoked($record))
                    ->action(fn (CertificateRecord $record, array $data) => DomainRefusal::guard(fn () => app(EventDispatcher::class)->dispatch(new CertificateRevocationRequested(
                        Id::generate(),
                        new \DateTimeImmutable('now'),
                        Id::fromString($record->id),
                        (string) $data['reason'],
                    )))),
            ]);
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListCertificates::route('/'),
            'view' => ViewCertificate::route('/{record}'),
        ];
    }
}

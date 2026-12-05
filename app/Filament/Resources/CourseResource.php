<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\Resources\CourseResource\Pages\ListCourses;
use App\Filament\Resources\CourseResource\Pages\ViewCourse;
use App\Filament\Support\CourseContent;
use App\Filament\Support\CourseRules;
use App\Filament\Support\CourseTitles;
use App\Filament\Support\DomainRefusal;
use App\Filament\Support\PanelRows;
use App\Filament\Support\TranslationRefusal;
use App\Support\OutboxNow;
use App\Support\PanelDate;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Vakproef\Catalog\Domain\CourseRepository;
use Vakproef\Catalog\Domain\Event\CourseArchivalRequested;
use Vakproef\Catalog\Domain\Event\CourseCreationRequested;
use Vakproef\Catalog\Domain\Event\CoursePublicationRequested;
use Vakproef\Catalog\Domain\Event\LessonAdditionRequested;
use Vakproef\Catalog\Domain\Exception\CourseNotOpenForEnrollment;
use Vakproef\Catalog\Infrastructure\Persistence\CourseRecord;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Exception\DomainRuleViolation;
use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Domain\Event\TraineeInvitationRequested;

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
                    ->label(__('catalog.field.code'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('title')
                    ->label(__('catalog.course_title'))
                    ->searchable()
                    // In the panel's language, not the column's: one course, two titles.
                    ->state(fn (CourseRecord $record): string => app(CourseTitles::class)->of($record)),
                TextColumn::make('status')
                    ->label(__('panel.table.status'))
                    // In words, like every other state in the panel: the column stores
                    // `published` and the page that reads Dutch said so.
                    ->formatStateUsing(fn (mixed $state): string => app(PanelRows::class)->status(is_string($state) ? $state : null))
                    ->badge(),
                TextColumn::make('published_at')
                    ->label(__('catalog.published'))
                    ->dateTime(PanelDate::dateTime())
                    ->placeholder('-'),
                TextColumn::make('archived_at')
                    ->label(__('catalog.archived'))
                    ->dateTime(PanelDate::dateTime())
                    ->placeholder('-'),
                // Counted on the catalog connection, in the same query as the rows.
                TextColumn::make('lessons_count')
                    ->label(__('catalog.lessons'))
                    ->counts('lessons')
                    ->numeric(),
            ])
            ->headerActions([
                Action::make('create')
                    ->label(__('catalog.title').' +')
                    // A title per shipped locale, because the aggregate - not this form -
                    // decides that a course is publishable: one title made every course
                    // created here unpublishable, and the refusal named a uuid.
                    ->schema([
                        TextInput::make('code')->label(__('catalog.field.code'))->required()->maxLength(32),
                        TextInput::make('title_nl')->label(__('catalog.field.title_nl'))->required()->maxLength(255),
                        TextInput::make('title_en')->label(__('catalog.field.title_en'))->maxLength(255),
                    ])
                    ->action(function (array $data): void {
                        // Generated here, not inside the chain: the translations are written
                        // through the same content path the "Cursustekst" action uses, and
                        // that path needs the id of the course that was just created.
                        $courseId = Id::generate();

                        DomainRefusal::guard(function () use ($courseId, $data): void {
                            app(EventDispatcher::class)->dispatch(new CourseCreationRequested(
                                Id::generate(),
                                new \DateTimeImmutable('now'),
                                $courseId,
                                (string) $data['code'],
                                (string) $data['title_nl'],
                            ));

                            app(CourseContent::class)->saveCourse($courseId, $data);
                        });
                    }),
            ])
            ->recordActions([
                ViewAction::make()
                    ->label(__('panel.action.view'))
                    ->icon('heroicon-o-eye')
                    ->iconButton(),
                Action::make('publish')
                    ->label(__('catalog.publish_action'))
                    ->icon('heroicon-o-check-circle')
                    ->iconButton()
                    ->requiresConfirmation()
                    // Asked of the aggregate, never re-implemented here: a course with no
                    // lessons has nothing to publish, so the action is not offered.
                    ->visible(fn (CourseRecord $record): bool => app(CourseRules::class)->canBePublished($record))
                    ->action(fn (CourseRecord $record) => DomainRefusal::guard(
                        fn () => app(EventDispatcher::class)->dispatch(new CoursePublicationRequested(
                            Id::generate(),
                            new \DateTimeImmutable('now'),
                            Id::fromString($record->id),
                        )),
                        // The one refusal a person can act on: say which field and which
                        // language, and open the page where that field is typed.
                        fn (Notification $notification, DomainRuleViolation $refusal): Notification => TranslationRefusal::decorate(
                            $notification,
                            $refusal,
                            ViewCourse::getUrl(['record' => $record->id]),
                        ),
                    )),
                Action::make('archive')
                    ->label(__('catalog.archive_action'))
                    ->icon('heroicon-o-archive-box')
                    ->iconButton()
                    ->requiresConfirmation()
                    ->visible(fn (CourseRecord $record): bool => app(CourseRules::class)->canBeArchived($record))
                    ->action(fn (CourseRecord $record) => DomainRefusal::guard(fn () => app(EventDispatcher::class)->dispatch(new CourseArchivalRequested(
                        Id::generate(),
                        new \DateTimeImmutable('now'),
                        Id::fromString($record->id),
                    )))),
                Action::make('addLesson')
                    ->label(__('catalog.lesson_add'))
                    ->icon('heroicon-o-plus-circle')
                    ->iconButton()
                    ->schema([
                        TextInput::make('title')->required()->maxLength(255),
                    ])
                    ->visible(fn (CourseRecord $record): bool => app(CourseRules::class)->canBeEdited($record))
                    ->action(fn (CourseRecord $record, array $data) => DomainRefusal::guard(fn () => app(EventDispatcher::class)->dispatch(new LessonAdditionRequested(
                        Id::generate(),
                        new \DateTimeImmutable('now'),
                        Id::fromString($record->id),
                        Id::generate(),
                        (string) $data['title'],
                    )))),
                Action::make('invite')
                    ->icon('heroicon-o-envelope')
                    ->iconButton()
                    // Its own key, never the mail's CTA: a button that invites somebody is
                    // not a button that chooses a password, and a test keeps them apart.
                    ->label(__('catalog.invite'))
                    ->modalHeading(__('catalog.invite'))
                    ->modalSubmitActionLabel(__('catalog.invite_submit'))
                    ->schema([
                        TextInput::make('name')->label(__('catalog.invite_name'))->required()->maxLength(120),
                        TextInput::make('email')->label(__('catalog.invite_email'))->email()->required()->maxLength(255),
                    ])
                    // Offered while the course can still be written to: the "can it take a
                    // learner" answer is the disabled state below, which needs the action
                    // to be there to say it.
                    ->visible(fn (CourseRecord $record): bool => app(CourseRules::class)->canBeEdited($record))
                    // A draft course takes no learners, so it offers no invitation. The
                    // action stays visible and says why instead of vanishing: an admin who
                    // wonders where the button went is a support ticket.
                    ->disabled(fn (CourseRecord $record): bool => ! app(CourseRules::class)->canInvite($record))
                    ->tooltip(fn (CourseRecord $record): ?string => app(CourseRules::class)->canInvite($record)
                        ? null
                        : (string) __('catalog.invite_needs_published'))
                    ->action(function (CourseRecord $record, array $data): void {
                        DomainRefusal::guard(function () use ($record, $data): void {
                            // Or the seat cannot be granted: asked of the aggregate again,
                            // at the moment of the write, so the answer the button was drawn
                            // with cannot be the wrong one. A course that stopped being
                            // published between the two mails nothing, creates no trainee and
                            // no enrollment - the refusal happens before the invitation.
                            $course = app(CourseRepository::class)->get(Id::fromString($record->id));

                            if ($course === null || ! $course->acceptsLearners()) {
                                throw CourseNotOpenForEnrollment::for($record->id);
                            }

                            // The seat is reserved here and filled when the invitation is
                            // accepted: the envelope carries the enrollment id, so
                            // Enrollment can create the row from the fact event without a
                            // call back.
                            // The title goes with the intent: the seat notice names the
                            // course, and no other context may read this one's catalogue.
                            app(EventDispatcher::class)->dispatch(new TraineeInvitationRequested(
                                Id::generate(),
                                new \DateTimeImmutable('now'),
                                Id::generate(),
                                (string) $data['name'],
                                (string) $data['email'],
                                Id::fromString($record->id),
                                Id::generate(),
                                $course->title(),
                            ));

                            // The confirmation is a promise about a seat, so the seat exists
                            // before it is shown: the enrollment is created from the relayed
                            // fact in this request, not by a scheduler a minute later. Inside
                            // the guard on purpose - a refusal here is a notification, not a
                            // 500 after the invitation already left.
                            app(OutboxNow::class)->reservation();

                            Notification::make()
                                ->title(__('catalog.invite_sent', ['email' => (string) $data['email']]))
                                ->success()
                                ->send();
                        });
                    }),
            ]);
    }

    /**
     * The course page shows the curriculum it is about: a lesson that is added and then
     * invisible makes the panel unusable, not merely plain.
     */
    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('catalog.lessons'))
                ->schema([
                    RepeatableEntry::make('lessons')
                        ->label('')
                        ->placeholder(__('catalog.no_lessons'))
                        ->columns(2)
                        ->schema([
                            TextEntry::make('position')->label(__('catalog.position')),
                            TextEntry::make('title')->label(__('catalog.lesson_title')),
                        ]),
                ]),
        ]);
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
